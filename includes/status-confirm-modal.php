<?php
/**
 * Denthub Dental Clinic - Shared confirmation modal for appointment status changes.
 *
 * Include once per page, after bootstrap.bundle.min.js.
 * Mark each status update form with:
 *   data-status-form
 *   data-appointment-ref="APT000001"
 *   data-current-status="pending"
 *   data-patient-name="Full Name"
 *   data-appointment-schedule="December 03, 2026 at 11:00 AM"
 *
 * Changing the status dropdown opens this modal. The Update buttons are not
 * required on listing pages. Nothing is submitted until the user confirms.
 */
?>
<div class="modal fade dh-status-modal" id="dhStatusConfirmModal" tabindex="-1" aria-labelledby="dhStatusConfirmTitle" aria-hidden="true" data-bs-backdrop="true" data-bs-keyboard="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="dhStatusConfirmTitle"><i class="bi bi-arrow-repeat me-2"></i>Confirm status change</h5>
                <button type="button" class="btn-close btn-close-white" data-dh-status-cancel aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info py-2 px-3 mb-3 d-none" id="dhStatusModalNotice" role="status">No changes were made; the appointment already has this status.</div>
                <p class="dh-status-modal-lead">Change the status of this appointment? The patient may be notified by email.</p>

                <div class="dh-status-modal-transition" role="group" aria-label="Appointment status transition">
                    <span class="dh-status-modal-transition-label">Appointment status transition</span>
                    <div class="dh-status-modal-transition-flow">
                        <span class="dh-status-modal-pill dh-status-modal-pill-from" id="dhStatusModalFrom">-</span>
                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        <span class="dh-status-modal-pill dh-status-modal-pill-to" id="dhStatusModalTo">-</span>
                    </div>
                </div>

                <dl class="dh-status-modal-summary mb-0">
                    <div class="dh-status-modal-row">
                        <dt>Patient</dt>
                        <dd id="dhStatusModalPatient">-</dd>
                    </div>
                    <div class="dh-status-modal-row">
                        <dt>Schedule</dt>
                        <dd id="dhStatusModalSchedule">-</dd>
                    </div>
                    <div class="dh-status-modal-row">
                        <dt>Reference</dt>
                        <dd><code id="dhStatusModalRef">-</code></dd>
                    </div>
                </dl>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-dh-status-cancel>Cancel</button>
                <button type="button" class="btn btn-primary" id="dhStatusConfirmBtn" disabled>Confirm (3)</button>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var modalEl = document.getElementById('dhStatusConfirmModal');
    if (!modalEl || !window.bootstrap || !window.bootstrap.Modal) { return; }

    // Keep the dialog at the root stacking context. Pages such as the dentist
    // listing place the include inside main.denthub-main (position: relative;
    // z-index: 1), which would trap the modal below the body-level backdrop.
    if (modalEl.parentNode !== document.body) {
        document.body.appendChild(modalEl);
    }

    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    var fromEl = document.getElementById('dhStatusModalFrom');
    var toEl = document.getElementById('dhStatusModalTo');
    var refEl = document.getElementById('dhStatusModalRef');
    var patientEl = document.getElementById('dhStatusModalPatient');
    var scheduleEl = document.getElementById('dhStatusModalSchedule');
    var confirmBtn = document.getElementById('dhStatusConfirmBtn');
    var noticeEl = document.getElementById('dhStatusModalNotice');

    var COUNTDOWN_SECONDS = 3;
    var pendingForm = null;
    var originalSelect = null;
    var originalValue = '';
    var countdownTimer = null;
    var submitting = false;

    function clearCountdown() {
        if (countdownTimer !== null) {
            window.clearInterval(countdownTimer);
            countdownTimer = null;
        }
    }

    function resetConfirm() {
        clearCountdown();
        submitting = false;
        confirmBtn.disabled = true;
        confirmBtn.textContent = 'Confirm (' + COUNTDOWN_SECONDS + ')';
        confirmBtn.classList.remove('d-none');
        if (noticeEl) { noticeEl.classList.add('d-none'); }
        modalEl.classList.remove('dh-status-modal-busy');
    }

    function startCountdown() {
        clearCountdown();
        var remaining = COUNTDOWN_SECONDS;
        confirmBtn.disabled = true;
        confirmBtn.textContent = 'Confirm (' + remaining + ')';
        countdownTimer = window.setInterval(function () {
            remaining -= 1;
            if (remaining > 0) {
                confirmBtn.textContent = 'Confirm (' + remaining + ')';
            } else {
                clearCountdown();
                confirmBtn.textContent = 'Confirm';
                confirmBtn.disabled = false;
            }
        }, 1000);
    }

    function restoreSelect() {
        if (originalSelect) {
            var hasOption = Array.prototype.some.call(originalSelect.options, function (option) {
                return option.value === originalValue;
            });
            if (hasOption) { originalSelect.value = originalValue; }
        }
        originalSelect = null;
        originalValue = '';
    }

    function labelForValue(select, value) {
        if (select) {
            for (var i = 0; i < select.options.length; i++) {
                if (select.options[i].value === value) {
                    return select.options[i].textContent.trim();
                }
            }
        }
        if (!value) { return '-'; }
        return value.replace(/_/g, ' ').replace(/\b\w/g, function (letter) {
            return letter.toUpperCase();
        });
    }

    function openModal(form, select) {
        if (!form || !select || submitting) { return; }
        if (modalEl.classList.contains('show')) { return; }
        var current = form.getAttribute('data-current-status') || '';
        if (select.value === current) { return; }

        pendingForm = form;
        originalSelect = select;
        originalValue = current || select.value;

        var option = select.options[select.selectedIndex];
        refEl.textContent = form.getAttribute('data-appointment-ref') || '-';
        patientEl.textContent = form.getAttribute('data-patient-name') || '-';
        scheduleEl.textContent = form.getAttribute('data-appointment-schedule') || '-';
        fromEl.textContent = labelForValue(select, current);
        toEl.textContent = option ? option.textContent.trim() : labelForValue(select, select.value);

        resetConfirm();
        modal.show();
    }

    // Delegated so rows replaced by AJAX filters keep working.
    document.addEventListener('change', function (event) {
        var select = event.target;
        if (!select || !select.matches || !select.matches('form[data-status-form] select[name="status"]')) { return; }
        var form = select.closest('form[data-status-form]');
        if (!form) { return; }
        var current = form.getAttribute('data-current-status') || '';
        if (select.value === current) { return; }
        openModal(form, select);
    });

    // Fallback for pages that still have a submit button.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !form.matches || !form.matches('form[data-status-form]')) { return; }
        event.preventDefault();
        if (submitting) { return; }
        var select = form.querySelector('select[name="status"]');
        if (!select) { return; }
        var current = form.getAttribute('data-current-status') || '';
        if (select.value === current) {
            restoreSelect();
            pendingForm = null;
            return;
        }
        openModal(form, select);
    });

    Array.prototype.forEach.call(modalEl.querySelectorAll('[data-dh-status-cancel]'), function (button) {
        button.addEventListener('click', function () {
            if (submitting) { return; }
            modal.hide();
        });
    });

    confirmBtn.addEventListener('click', function () {
        if (!pendingForm || submitting || confirmBtn.disabled) { return; }
        submitting = true;
        clearCountdown();
        confirmBtn.disabled = true;
        confirmBtn.textContent = 'Updating…';
        modalEl.classList.add('dh-status-modal-busy');
        var form = pendingForm;
        Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"]'), function (button) {
            button.disabled = true;
        });
        // form.submit() bypasses the submit listener, so the modal is not shown twice.
        HTMLFormElement.prototype.submit.call(form);
    });

    modalEl.addEventListener('shown.bs.modal', function () {
        startCountdown();
    });

    modalEl.addEventListener('hide.bs.modal', function (event) {
        if (submitting) { event.preventDefault(); }
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        clearCountdown();
        if (!submitting) {
            restoreSelect();
            pendingForm = null;
        }
        resetConfirm();
    });
})();
</script>
