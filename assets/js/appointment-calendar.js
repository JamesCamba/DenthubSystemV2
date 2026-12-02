/**
 * Denthub - Detailed appointment calendar for the Admin and Dentist pages.
 *
 * Weekly view renders real appointments as time-positioned blocks from a single
 * range query (see api/get-calendar-appointments.php). The existing monthly
 * availability view is kept as an alternative and still uses the availability
 * APIs. Patient-facing calendars are not affected by this script.
 */
(function () {
    'use strict';

    var root = document.getElementById('dhCalendar');
    if (!root) return;

    // Receptionist calendars use the branch-scoped staff endpoints (server
    // side force the branch from the session).
    var role = root.dataset.role === 'dentist' ? 'dentist' : 'admin';
    var openUrl = root.dataset.openUrl || 'view-appointment.php';
    var appointmentsUrl = root.dataset.appointmentsUrl;
    var availabilityUrl = root.dataset.availabilityUrl;
    var daySlotsUrl = root.dataset.daySlotsUrl;

    var MIN_DATE = parseDate(root.dataset.minDate);
    var MAX_DATE = parseDate(root.dataset.maxDate);
    var TODAY = parseDate(root.dataset.today) || new Date();
    var TODAY_STR = formatDate(TODAY);

    var OPEN_MINUTES = 10 * 60;   // 10:00 AM
    var CLOSE_MINUTES = 18 * 60;  // 6:00 PM
    var TOTAL_MINUTES = CLOSE_MINUTES - OPEN_MINUTES;
    var SLOT_PX = 32;             // 30 minutes
    var WEEK_HEIGHT = (TOTAL_MINUTES / 30) * SLOT_PX;

    var APPOINTMENT_CACHE_MS = 20000;
    var AVAILABILITY_CACHE_MS = 30000;

    var view = 'week';
    var initial = parseDate(root.dataset.initialDate) || TODAY;
    var weekStart = startOfWeek(initial);
    var monthCursor = new Date(initial.getFullYear(), initial.getMonth(), 1);

    var appointmentAbort = null;
    var appointmentSeq = 0;
    var appointmentCache = { key: '', at: 0, data: null };

    var availabilityAbort = null;
    var availabilitySeq = 0;
    var availabilityCache = { key: '', at: 0, data: null };

    var dayAbort = null;

    var modalEl = document.getElementById('appointmentModal');
    // The dialog is authored inside the page wrapper; move it to <body> so the
    // Bootstrap backdrop and dialog share the root stacking context.
    if (modalEl && modalEl.parentNode !== document.body) {
        document.body.appendChild(modalEl);
    }
    var modal = null;
    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
        modal = new window.bootstrap.Modal(modalEl);

        // Clicking outside the dialog closes the modal. The check uses the
        // modal container itself, so clicks inside the dialog are ignored.
        modalEl.addEventListener('click', function (event) {
            if (event.target === modalEl) modal.hide();
        });
        document.addEventListener('click', function (event) {
            if (event.target && event.target.classList && event.target.classList.contains('modal-backdrop')) {
                modal.hide();
            }
        });
    }

    var branchSelect = document.getElementById('calendarBranch');
    var dentistSelect = document.getElementById('calendarDentist');
    var weekView = document.getElementById('weekView');
    var monthView = document.getElementById('monthView');
    var weekBtn = document.getElementById('weekViewBtn');
    var monthBtn = document.getElementById('monthViewBtn');
    var todayBtn = document.getElementById('todayBtn');
    var prevBtn = document.getElementById('prevMonthBtn');
    var nextBtn = document.getElementById('nextMonthBtn');
    var rangeLabel = document.getElementById('monthLabel');
    var weekGrid = document.getElementById('calendarWeekGrid');
    var weekScroll = document.getElementById('calendarWeekScroll');

    // ---------- Date helpers (local dates, no UTC shifting) ----------
    function parseDate(value) {
        if (!value || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
        var parts = value.split('-');
        return new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
    }

    function formatDate(date) {
        return date.getFullYear() + '-' + pad2(date.getMonth() + 1) + '-' + pad2(date.getDate());
    }

    function pad2(value) {
        return String(value).padStart(2, '0');
    }

    function addDays(date, days) {
        var copy = new Date(date.getFullYear(), date.getMonth(), date.getDate());
        copy.setDate(copy.getDate() + days);
        return copy;
    }

    function startOfWeek(date) {
        var copy = new Date(date.getFullYear(), date.getMonth(), date.getDate());
        copy.setDate(copy.getDate() - copy.getDay());
        return copy;
    }

    function clampDate(date) {
        if (MIN_DATE && date < MIN_DATE) date = new Date(MIN_DATE.getTime());
        if (MAX_DATE && date > MAX_DATE) date = new Date(MAX_DATE.getTime());
        return date;
    }

    function timeToMinutes(value) {
        if (!value) return OPEN_MINUTES;
        var parts = String(value).split(':');
        return Number(parts[0]) * 60 + Number(parts[1] || 0);
    }

    function hourLabel(hour24) {
        var suffix = hour24 >= 12 ? 'PM' : 'AM';
        var display = hour24 % 12 === 0 ? 12 : hour24 % 12;
        return display + ' ' + suffix;
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function branchValue() {
        return branchSelect ? (branchSelect.value || '0') : '0';
    }

    function dentistValue() {
        return dentistSelect ? (dentistSelect.value || '') : '';
    }

    function create(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = text;
        return node;
    }

    // ---------- View switching ----------
    function setView(next) {
        view = next;
        var isWeek = view === 'week';
        weekView.classList.toggle('d-none', !isWeek);
        monthView.classList.toggle('d-none', isWeek);
        weekBtn.classList.toggle('active', isWeek);
        monthBtn.classList.toggle('active', !isWeek);
        weekBtn.setAttribute('aria-pressed', isWeek ? 'true' : 'false');
        monthBtn.setAttribute('aria-pressed', isWeek ? 'false' : 'true');
        updateRangeLabel();
        if (isWeek) {
            loadAppointments();
        } else {
            loadAvailability();
        }
    }

    function updateRangeLabel() {
        if (!rangeLabel) return;
        if (view === 'week') {
            var end = addDays(weekStart, 6);
            var sameMonth = weekStart.getMonth() === end.getMonth();
            var startText = weekStart.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
            var endText = end.toLocaleDateString('en-US', sameMonth ? { day: 'numeric' } : { month: 'short', day: 'numeric' });
            rangeLabel.textContent = startText + ' – ' + endText + ', ' + end.getFullYear();
        } else {
            rangeLabel.textContent = monthCursor.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
        }
    }

    // ---------- Appointments (weekly) ----------
    function loadAppointments() {
        var branchId = branchValue();
        if (!branchId || branchId === '0') return;

        var start = formatDate(weekStart);
        var end = formatDate(addDays(weekStart, 6));
        var url = appointmentsUrl + '?role=' + encodeURIComponent(role)
            + '&branch_id=' + encodeURIComponent(branchId)
            + '&start=' + encodeURIComponent(start)
            + '&end=' + encodeURIComponent(end);

        if (role === 'admin') {
            var dentist = dentistValue();
            if (dentist) url += '&dentist_id=' + encodeURIComponent(dentist);
        }

        if (appointmentCache.data && appointmentCache.key === url
            && (Date.now() - appointmentCache.at) < APPOINTMENT_CACHE_MS) {
            renderWeek(appointmentCache.data);
            return;
        }

        if (appointmentAbort) appointmentAbort.abort();
        var controller = new AbortController();
        appointmentAbort = controller;
        var seq = ++appointmentSeq;

        showWeekLoading();

        fetch(url, { signal: controller.signal, headers: { 'Accept': 'application/json' } })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (seq !== appointmentSeq || controller !== appointmentAbort) return; // superseded
                if (!data || !data.success) {
                    showWeekError('Unable to load appointments for this week.');
                    return;
                }
                appointmentCache = { key: url, at: Date.now(), data: data };
                renderWeek(data);
            })
            .catch(function (error) {
                if (error && error.name === 'AbortError') return;
                if (seq !== appointmentSeq) return;
                showWeekError('Unable to load appointments for this week.');
            });
    }

    function showWeekLoading() {
        weekGrid.innerHTML = '';
        var box = create('div', 'dh-cal-loading');
        box.appendChild(create('span', 'spinner-border spinner-border-sm me-2'));
        box.appendChild(document.createTextNode('Loading appointments…'));
        weekGrid.appendChild(box);
    }

    function showWeekError(message) {
        weekGrid.innerHTML = '';
        var box = create('div', 'dh-cal-empty');
        box.appendChild(create('i', 'bi bi-exclamation-circle me-2'));
        box.appendChild(document.createTextNode(message));
        weekGrid.appendChild(box);
    }

    function renderWeek(data) {
        var appointments = Array.isArray(data.appointments) ? data.appointments : [];
        var closures = data.closures || {};
        var byDate = {};

        appointments.forEach(function (appointment) {
            if (!byDate[appointment.appointment_date]) byDate[appointment.appointment_date] = [];
            byDate[appointment.appointment_date].push(appointment);
        });

        weekGrid.innerHTML = '';

        var head = create('div', 'dh-cal-head');
        head.appendChild(create('div', 'dh-cal-head-axis'));
        for (var i = 0; i < 7; i++) {
            var day = addDays(weekStart, i);
            var key = formatDate(day);
            var cell = create('div', 'dh-cal-dayhead');
            if (key === TODAY_STR) cell.classList.add('is-today');

            var dow = create('span', 'dh-cal-dow', day.toLocaleDateString('en-US', { weekday: 'short' }));
            var num = create('span', 'dh-cal-daynum', String(day.getDate()));
            var meta = create('span', 'dh-cal-daymeta');
            if (closures[key]) {
                meta.textContent = 'Closed';
                cell.classList.add('is-closed');
                cell.title = closures[key];
            } else {
                var count = (byDate[key] || []).length;
                meta.textContent = count === 0 ? '—' : count + (count === 1 ? ' appt' : ' appts');
            }
            var title = create('span', 'dh-cal-daytitle');
            title.appendChild(dow);
            title.appendChild(num);
            cell.appendChild(title);
            cell.appendChild(meta);
            head.appendChild(cell);
        }
        weekGrid.appendChild(head);

        var body = create('div', 'dh-cal-body');

        var axis = create('div', 'dh-cal-axis');
        axis.style.height = WEEK_HEIGHT + 'px';
        for (var hour = 10; hour <= 18; hour++) {
            var tick = create('span', 'dh-cal-tick', hourLabel(hour));
            tick.style.top = ((hour * 60 - OPEN_MINUTES) / TOTAL_MINUTES * 100) + '%';
            axis.appendChild(tick);
        }
        body.appendChild(axis);

        for (var d = 0; d < 7; d++) {
            var date = addDays(weekStart, d);
            var dateKey = formatDate(date);
            var column = create('div', 'dh-cal-col');
            column.style.height = WEEK_HEIGHT + 'px';
            if (dateKey === TODAY_STR) column.classList.add('is-today');
            if (closures[dateKey]) {
                column.classList.add('is-closed');
                column.title = closures[dateKey];
            }

            for (var slot = 0; slot < 16; slot++) {
                var row = create('div', slot % 2 === 0 ? 'dh-cal-slot is-hour' : 'dh-cal-slot');
                row.style.height = SLOT_PX + 'px';
                column.appendChild(row);
            }

            var overlay = create('div', 'dh-cal-blocks');
            var dayAppointments = layoutAppointments(byDate[dateKey] || []);
            dayAppointments.forEach(function (appointment) {
                overlay.appendChild(renderAppointmentBlock(appointment, dateKey, closures[dateKey]));
            });
            column.appendChild(overlay);
            body.appendChild(column);
        }

        weekGrid.appendChild(body);

        scrollWeekToNow(byDate[TODAY_STR] || []);
    }

    function scrollWeekToNow(todayAppointments) {
        if (!weekScroll) return;
        var now = new Date();
        var nowMinutes = now.getHours() * 60 + now.getMinutes();
        var weekContainsToday = false;
        for (var i = 0; i < 7; i++) {
            if (formatDate(addDays(weekStart, i)) === TODAY_STR) { weekContainsToday = true; break; }
        }
        if (!weekContainsToday) {
            weekScroll.scrollTop = 0;
            return;
        }
        var focus = nowMinutes;
        if (todayAppointments.length) {
            var first = timeToMinutes(todayAppointments[0].start_time);
            if (nowMinutes < OPEN_MINUTES || nowMinutes > CLOSE_MINUTES) focus = first;
        }
        var offset = ((Math.min(Math.max(focus, OPEN_MINUTES), CLOSE_MINUTES) - OPEN_MINUTES) / 30) * SLOT_PX;
        weekScroll.scrollTop = Math.max(0, offset - 90);
    }

    /**
     * Places overlapping appointments side by side without hiding any of them.
     * Items are grouped while their time ranges intersect, then each item gets
     * the first free lane within the group.
     */
    function layoutAppointments(list) {
        var items = list.map(function (appointment) {
            var start = Math.min(Math.max(timeToMinutes(appointment.start_time), OPEN_MINUTES), CLOSE_MINUTES);
            var end = Math.min(Math.max(timeToMinutes(appointment.end_time), start + 15), CLOSE_MINUTES);
            return {
                data: appointment,
                start: start,
                end: end
            };
        }).sort(function (a, b) {
            return a.start - b.start || a.end - b.end || a.data.appointment_id - b.data.appointment_id;
        });

        var groups = [];
        var current = null;
        items.forEach(function (item) {
            if (current && item.start < current.maxEnd) {
                current.items.push(item);
                current.maxEnd = Math.max(current.maxEnd, item.end);
            } else {
                current = { items: [item], maxEnd: item.end };
                groups.push(current);
            }
        });

        groups.forEach(function (group) {
            var laneEnds = [];
            group.items.forEach(function (item) {
                var lane = 0;
                while (lane < laneEnds.length && laneEnds[lane] > item.start) lane++;
                laneEnds[lane] = item.end;
                item.lane = lane;
            });
            group.items.forEach(function (item) {
                item.lanes = Math.max(laneEnds.length, 1);
            });
        });

        return items;
    }

    function renderAppointmentBlock(item, dateKey, closureReason) {
        var appointment = item.data;
        var top = (item.start - OPEN_MINUTES) / TOTAL_MINUTES * 100;
        var height = (item.end - item.start) / TOTAL_MINUTES * 100;

        var block = create('button', 'dh-cal-appt dh-cal-appt--' + appointment.status);
        block.type = 'button';
        block.style.top = top + '%';
        block.style.height = height + '%';
        block.style.left = 'calc(' + (item.lane / item.lanes * 100) + '% + 1px)';
        block.style.width = 'calc(' + (100 / item.lanes) + '% - 3px)';
        if ((item.end - item.start) <= 30) block.classList.add('is-compact');
        block.title = appointment.start_display + '–' + appointment.end_display + ' · '
            + appointment.patient_name + ' · ' + appointment.service_name
            + ' · ' + appointment.status_label;

        var time = create('span', 'dh-cal-appt-time',
            appointment.start_display + ' – ' + appointment.end_display);
        var name = create('span', 'dh-cal-appt-name', appointment.patient_name);
        var service = create('span', 'dh-cal-appt-service', appointment.service_name);

        block.appendChild(time);
        block.appendChild(name);
        block.appendChild(service);

        block.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            openAppointmentModal(appointment, closureReason);
        });

        return block;
    }

    // ---------- Appointment details modal ----------
    function openAppointmentModal(appointment, closureReason) {
        if (!modalEl) return;
        var body = document.getElementById('appointmentModalBody');
        var link = document.getElementById('appointmentModalLink');
        if (!body) return;

        var rows = [
            ['Reference', appointment.appointment_number],
            ['Date', appointment.date_display],
            ['Time', appointment.start_display + ' – ' + appointment.end_display],
            ['Branch', appointment.branch_name],
            ['Dentist', appointment.dentist_name || 'Unassigned'],
            ['Service', appointment.service_name],
            ['Duration', appointment.duration_minutes + ' minutes'],
            ['Patient', appointment.patient_name],
            ['Patient #', appointment.patient_number],
            ['Phone', appointment.phone],
            ['Email', appointment.email],
            ['Reason for visit', appointment.reason_for_visit],
            ['Notes', appointment.notes]
        ];

        var html = '<div class="dh-cal-modal-head">'
            + '<div><div class="dh-cal-modal-patient">' + escapeHtml(appointment.patient_name) + '</div>'
            + '<div class="dh-cal-modal-sub">' + escapeHtml(appointment.date_display) + ' · '
            + escapeHtml(appointment.start_display) + ' – ' + escapeHtml(appointment.end_display) + '</div></div>'
            + '<span class="dh-cal-badge dh-cal-badge--' + escapeHtml(appointment.status) + '">'
            + escapeHtml(appointment.status_label) + '</span></div>';

        if (closureReason) {
            html += '<div class="dh-cal-modal-note">Branch note: ' + escapeHtml(closureReason) + '</div>';
        }

        html += '<dl class="dh-cal-details">';
        rows.forEach(function (row) {
            var value = row[1];
            if (value === null || value === undefined || value === '') value = '—';
            html += '<div class="dh-cal-detail"><dt>' + escapeHtml(row[0]) + '</dt><dd>'
                + escapeHtml(value).replace(/\n/g, '<br>') + '</dd></div>';
        });
        html += '</dl>';

        body.innerHTML = html;

        if (link) {
            link.href = openUrl + '?id=' + encodeURIComponent(appointment.appointment_id);
            link.classList.remove('d-none');
        }

        if (modal) {
            modal.show();
        }
    }

    // ---------- Monthly availability (kept as an alternative view) ----------
    function loadAvailability() {
        var branchId = branchValue();
        if (!branchId || branchId === '0') return;
        var year = monthCursor.getFullYear();
        var month = monthCursor.getMonth() + 1;
        var url = availabilityUrl + '?role=' + encodeURIComponent(role)
            + '&branch_id=' + encodeURIComponent(branchId)
            + '&year=' + year + '&month=' + month;

        if (availabilityCache.data && availabilityCache.key === url
            && (Date.now() - availabilityCache.at) < AVAILABILITY_CACHE_MS) {
            renderMonth(availabilityCache.data);
            return;
        }

        if (availabilityAbort) availabilityAbort.abort();
        var controller = new AbortController();
        availabilityAbort = controller;
        var seq = ++availabilitySeq;

        fetch(url, { signal: controller.signal, headers: { 'Accept': 'application/json' } })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (seq !== availabilitySeq || controller !== availabilityAbort) return;
                if (!data || !data.success) return;
                availabilityCache = { key: url, at: Date.now(), data: data };
                renderMonth(data);
            })
            .catch(function () {});
    }

    function renderMonth(data) {
        var body = document.getElementById('calendarBody');
        if (!body) return;
        body.innerHTML = '';

        var year = data.year;
        var month = data.month;
        var firstDay = new Date(year, month - 1, 1);
        var startWeekDay = firstDay.getDay();
        var daysInMonth = new Date(year, month, 0).getDate();
        var dayMap = {};
        (data.days || []).forEach(function (day) { dayMap[day.date] = day; });

        var day = 1;
        for (var week = 0; week < 6; week++) {
            var tr = document.createElement('tr');
            for (var dow = 0; dow < 7; dow++) {
                var td = document.createElement('td');
                td.className = 'denthub-calendar-day';
                if ((week === 0 && dow < startWeekDay) || day > daysInMonth) {
                    td.innerHTML = '&nbsp;';
                } else {
                    var dateStr = year + '-' + pad2(month) + '-' + pad2(day);
                    var info = dayMap[dateStr] || { slots: 0, blocked: false };
                    var cls = '';
                    if (info.blocked) {
                        cls = 'cal-day-blocked';
                    } else if (info.slots >= 10) {
                        cls = 'cal-day-green';
                    } else if (info.slots >= 3) {
                        cls = 'cal-day-orange';
                    } else {
                        cls = 'cal-day-red';
                    }
                    td.classList.add(cls);
                    td.dataset.date = dateStr;
                    td.innerHTML = '<div class="fw-semibold">' + day + '</div><small>'
                        + (info.blocked ? 'Blocked' : (info.slots + ' slots')) + '</small>';
                    if (info.blocked && info.reason) td.title = info.reason;
                    (function (selectedDate) {
                        td.addEventListener('click', function () { loadDayDetails(selectedDate); });
                    })(dateStr);
                    day++;
                }
                tr.appendChild(td);
            }
            body.appendChild(tr);
            if (day > daysInMonth) break;
        }
    }

    function loadDayDetails(dateStr) {
        var branchId = branchValue();
        if (!branchId || branchId === '0') return;
        var container = document.getElementById('dayDetails');
        if (!container) return;
        container.innerHTML = '<p class="text-muted mb-0">Loading...</p>';

        if (dayAbort) dayAbort.abort();
        var controller = new AbortController();
        dayAbort = controller;

        var url = daySlotsUrl + '?role=' + encodeURIComponent(role)
            + '&branch_id=' + encodeURIComponent(branchId) + '&date=' + encodeURIComponent(dateStr);

        fetch(url, { signal: controller.signal, headers: { 'Accept': 'application/json' } })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (controller !== dayAbort) return;
                if (!data.success) {
                    container.innerHTML = '<p class="text-muted mb-0">Unable to load slots.</p>';
                    return;
                }
                if (data.blocked) {
                    container.innerHTML = '<p class="text-muted mb-0">This date is blocked. '
                        + (data.reason ? 'Reason: ' + escapeHtml(data.reason) : '') + '</p>';
                    return;
                }
                if (!data.dentists.length) {
                    container.innerHTML = '<p class="text-muted mb-0">No available slots for this date.</p>';
                    return;
                }
                var html = '<h6 class="fw-semibold mb-3">Available slots for ' + escapeHtml(dateStr) + '</h6>';
                data.dentists.forEach(function (dentist) {
                    html += '<div class="mb-2"><strong>' + escapeHtml(dentist.name) + '</strong><br>';
                    html += dentist.slots.map(function (slot) {
                        return '<span class="badge bg-light text-dark me-1 mb-1">' + escapeHtml(slot.display) + '</span>';
                    }).join(' ');
                    html += '</div>';
                });
                container.innerHTML = html;
            })
            .catch(function (error) {
                if (error && error.name === 'AbortError') return;
                if (controller !== dayAbort) return;
                container.innerHTML = '<p class="text-muted mb-0">Unable to load slots.</p>';
            });
    }

    // ---------- Navigation ----------
    function goPrevious() {
        if (view === 'week') {
            var previous = addDays(weekStart, -7);
            if (MIN_DATE && previous < startOfWeek(MIN_DATE)) return;
            weekStart = previous;
            updateRangeLabel();
            loadAppointments();
        } else {
            var cursor = new Date(monthCursor.getFullYear(), monthCursor.getMonth() - 1, 1);
            if (MIN_DATE && cursor < new Date(MIN_DATE.getFullYear(), MIN_DATE.getMonth(), 1)) return;
            monthCursor = cursor;
            updateRangeLabel();
            loadAvailability();
        }
    }

    function goNext() {
        if (view === 'week') {
            var next = addDays(weekStart, 7);
            if (MAX_DATE && next > startOfWeek(MAX_DATE)) return;
            weekStart = next;
            updateRangeLabel();
            loadAppointments();
        } else {
            var cursor = new Date(monthCursor.getFullYear(), monthCursor.getMonth() + 1, 1);
            if (MAX_DATE && cursor > new Date(MAX_DATE.getFullYear(), MAX_DATE.getMonth(), 1)) return;
            monthCursor = cursor;
            updateRangeLabel();
            loadAvailability();
        }
    }

    function goToday() {
        weekStart = startOfWeek(TODAY);
        monthCursor = new Date(TODAY.getFullYear(), TODAY.getMonth(), 1);
        updateRangeLabel();
        if (view === 'week') {
            loadAppointments();
        } else {
            loadAvailability();
        }
    }

    // ---------- Wiring ----------
    if (weekBtn) weekBtn.addEventListener('click', function () { setView('week'); });
    if (monthBtn) monthBtn.addEventListener('click', function () { setView('month'); });
    if (todayBtn) todayBtn.addEventListener('click', goToday);
    if (prevBtn) prevBtn.addEventListener('click', goPrevious);
    if (nextBtn) nextBtn.addEventListener('click', goNext);

    if (branchSelect) {
        branchSelect.addEventListener('change', function () {
            appointmentCache = { key: '', at: 0, data: null };
            availabilityCache = { key: '', at: 0, data: null };
            filterDentistsByBranch();
            if (view === 'week') loadAppointments(); else loadAvailability();
        });
    }

    if (dentistSelect) {
        dentistSelect.addEventListener('change', function () {
            appointmentCache = { key: '', at: 0, data: null };
            if (view === 'week') loadAppointments();
        });
    }

    function filterDentistsByBranch() {
        if (!dentistSelect) return;
        var branch = branchValue();
        var selected = dentistSelect.value;
        var selectedVisible = false;
        Array.prototype.forEach.call(dentistSelect.options, function (option) {
            if (!option.value) return;
            var matches = option.dataset.branch === branch;
            option.hidden = !matches;
            option.disabled = !matches;
            if (matches && option.value === selected) selectedVisible = true;
        });
        if (selected && !selectedVisible) dentistSelect.value = '';
    }

    // Returning to the page (back/forward cache) must not show stale appointments.
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) return;
        appointmentCache = { key: '', at: 0, data: null };
        availabilityCache = { key: '', at: 0, data: null };
        if (view === 'week') loadAppointments(); else loadAvailability();
    });

    // Keep the initial cursor inside the same navigable range as the month view.
    if (MIN_DATE && weekStart < startOfWeek(MIN_DATE)) weekStart = startOfWeek(MIN_DATE);
    if (MAX_DATE && weekStart > startOfWeek(MAX_DATE)) weekStart = startOfWeek(MAX_DATE);
    if (MIN_DATE && monthCursor < new Date(MIN_DATE.getFullYear(), MIN_DATE.getMonth(), 1)) {
        monthCursor = new Date(MIN_DATE.getFullYear(), MIN_DATE.getMonth(), 1);
    }
    if (MAX_DATE && monthCursor > new Date(MAX_DATE.getFullYear(), MAX_DATE.getMonth(), 1)) {
        monthCursor = new Date(MAX_DATE.getFullYear(), MAX_DATE.getMonth(), 1);
    }

    filterDentistsByBranch();
    setView('week');
})();
