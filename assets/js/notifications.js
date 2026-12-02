/* Denthub notification center: polling, search, filters, read/unread. */
(function () {
    'use strict';

    function ready(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    // The bell lives in a template that the shared top bar mounts after DOM
    // ready, so wait for it instead of binding once and giving up.
    ready(function () {
        var attempts = 0;
        (function boot() {
            var center = document.getElementById('dhNotificationCenter');
            if (!center) {
                if (attempts++ < 60) { window.setTimeout(boot, 100); }
                return;
            }
            init(center);
        })();
    });

    function init(center) {

        var button = document.getElementById('dhNotifButton');
        var panel = document.getElementById('dhNotifPanel');
        var dot = document.getElementById('dhNotifDot');
        var list = document.getElementById('dhNotifList');
        var search = document.getElementById('dhNotifSearch');
        var markAll = document.getElementById('dhNotifMarkAll');
        var filters = Array.prototype.slice.call(center.querySelectorAll('.dh-notif-filter'));
        var endpoint = center.getAttribute('data-notif-endpoint') || '../api/notifications.php';
        var filter = 'all';
        var term = '';
        var open = false;
        var loading = false;
        var lastItems = [];
        var pollTimer = null;

        function request(params, options) {
            var query = new URLSearchParams(params);
            var url = endpoint + (endpoint.indexOf('?') === -1 ? '?' : '&') + query.toString();
            return fetch(url, Object.assign({ credentials: 'same-origin', headers: { 'Accept': 'application/json' } }, options || {}))
                .then(function (res) {
                    if (!res.ok) { throw new Error('HTTP ' + res.status); }
                    return res.json();
                });
        }

        function post(data) {
            var body = new URLSearchParams(data);
            return fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json' },
                body: body.toString()
            }).then(function (res) {
                if (!res.ok) { throw new Error('HTTP ' + res.status); }
                return res.json();
            });
        }

        function setDot(count) {
            if (!dot) { return; }
            if (count > 0) {
                dot.hidden = false;
                dot.textContent = count > 9 ? '9+' : String(count);
            } else {
                dot.hidden = true;
                dot.textContent = '';
            }
        }

        function empty(message) {
            list.innerHTML = '';
            var p = document.createElement('p');
            p.className = 'dh-notif-empty';
            p.textContent = message;
            list.appendChild(p);
        }

        function render(items) {
            lastItems = items || [];
            list.innerHTML = '';
            if (!lastItems.length) {
                empty(term ? 'No notifications match your search.' : (filter === 'unread' ? 'You have no unread notifications.' : 'No notifications yet.'));
                return;
            }
            var frag = document.createDocumentFragment();
            lastItems.forEach(function (item) {
                var row = document.createElement('div');
                row.className = 'dh-notif-item' + (item.is_read ? '' : ' is-unread');
                row.setAttribute('data-id', item.id || item.notification_id);

                var main = document.createElement(item.url ? 'a' : 'div');
                main.className = 'dh-notif-item-main';
                if (item.url) { main.href = item.url; }
                var title = document.createElement('span');
                title.className = 'dh-notif-item-title';
                title.textContent = item.title || 'Notification';
                var msg = document.createElement('span');
                msg.className = 'dh-notif-item-msg';
                msg.textContent = item.message || '';
                var time = document.createElement('span');
                time.className = 'dh-notif-item-time';
                time.textContent = item.time_ago || '';
                main.appendChild(title);
                main.appendChild(msg);
                main.appendChild(time);

                var toggle = document.createElement('button');
                toggle.type = 'button';
                toggle.className = 'dh-notif-toggle';
                toggle.title = item.is_read ? 'Mark as unread' : 'Mark as read';
                toggle.setAttribute('aria-label', toggle.title);
                toggle.innerHTML = item.is_read ? '<i class="bi bi-envelope"></i>' : '<i class="bi bi-envelope-open"></i>';
                toggle.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    var id = parseInt(row.getAttribute('data-id'), 10);
                    if (!id) { return; }
                    post({ action: item.is_read ? 'set_unread' : 'set_read', id: String(id) })
                        .then(function (res) {
                            if (res && res.unread !== undefined) { setDot(res.unread); }
                            load(true);
                        })
                        .catch(function () {});
                });

                main.addEventListener('click', function (event) {
                    var id = parseInt(row.getAttribute('data-id'), 10);
                    if (id && !item.is_read) {
                        post({ action: 'set_read', id: String(id) }).catch(function () {});
                    }
                    if (!item.url) { event.preventDefault(); }
                });

                row.appendChild(main);
                row.appendChild(toggle);
                frag.appendChild(row);
            });
            list.appendChild(frag);
        }

        function load(force) {
            if (loading && !force) { return; }
            loading = true;
            request({ filter: filter, q: term })
                .then(function (data) {
                    if (!data || !data.success) { throw new Error('bad response'); }
                    setDot(data.unread || 0);
                    render(data.items || []);
                })
                .catch(function () {
                    if (open) { empty('Could not load notifications. Retrying shortly.'); }
                })
                .then(function () { loading = false; });
        }

        function setOpen(next) {
            open = next;
            panel.hidden = !next;
            button.setAttribute('aria-expanded', next ? 'true' : 'false');
            center.classList.toggle('is-open', next);
            if (next) {
                load(true);
                window.setTimeout(function () { if (search) { search.focus(); } }, 50);
            }
        }

        button.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            setOpen(!open);
        });

        panel.addEventListener('click', function (event) { event.stopPropagation(); });

        document.addEventListener('click', function () {
            if (open) { setOpen(false); }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && open) {
                setOpen(false);
                button.focus();
            }
        });

        filters.forEach(function (btn) {
            btn.addEventListener('click', function () {
                filters.forEach(function (other) { other.classList.remove('is-active'); });
                btn.classList.add('is-active');
                filter = btn.getAttribute('data-filter') || 'all';
                load(true);
            });
        });

        var searchTimer = null;
        if (search) {
            search.addEventListener('input', function () {
                term = search.value.trim();
                window.clearTimeout(searchTimer);
                searchTimer = window.setTimeout(function () { load(true); }, 250);
            });
        }

        if (markAll) {
            markAll.addEventListener('click', function () {
                post({ action: 'mark_all_read' })
                    .then(function (res) {
                        if (res && res.unread !== undefined) { setDot(res.unread); }
                        load(true);
                    })
                    .catch(function () {});
            });
        }

        function startPolling() {
            if (pollTimer) { return; }
            pollTimer = window.setInterval(function () {
                if (document.hidden) { return; }
                load(false);
                if (open) { /* keep the open list fresh */ }
            }, 45000);
        }

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) { load(false); }
        });

        window.addEventListener('focus', function () { load(false); });

        // Initial unread count and periodic polling.
        load(false);
        startPolling();
    }
})();
