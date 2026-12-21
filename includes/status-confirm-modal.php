<?php
/**
 * Denthub Dental Clinic - Shared confirmation modal for appointment status changes.
 *
 * Include once per page, after bootstrap.bundle.min.js.
 * Mark each status update form with:
 *   data-status-form
 *   data-appointment-ref="APT000001"
 *   data-current-status="pending"
 */
?>
<div class="modal fade dh-status-modal" id="dhStatusConfirmModal" tabindex="-1" aria-labelledby="dhStatusConfirmTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="dhStatusConfirmTitle"><i class="bi bi-arrow-repeat me-2"></i>Confirm status change</h5>
                <button type="button" class="btn-close btn-close-white" data-dh-status-cancel aria-label="Cancel"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info py-2 px-3 mb-3 d-none" id="dhStatusModalNotice" role="status">No changes were made; the appointment already has this status.</div>
                <p class="mb-3">Change the status of this appointment? The patient may be notified by email.</p>
                <dl class="dh-status-modal-summary mb-0">
                    <div class="dh-status-modal-row">
                        <dt>Appointment</dt>
                        <dd><code id="dhStatusModalRef">-</code></dd>
                    </div>
                    <div class="dh-status-modal-row">
                        <dt>New status</dt>
                        <dd><span class="dh-status-modal-pill" id="dhStatusModalStatus">-</span></dd>
                    </div>
                </dl>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-dh-status-cancel>Cancel</button>
                <button type="button" class="btn btn-primary" id="dhStatusConfirmBtn">Confirm update</button>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var modalEl = document.getElementById('dhStatusConfirmModal');
    if (!modalEl || !window.bootstrap || !window.bootstrap.Modal) { return; }
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    var refEl = document.getElementById('dhStatusModalRef');
    var statusEl = document.getElementById('dhStatusModalStatus');
    var confirmBtn = document.getElementById('dhStatusConfirmBtn');
    var noticeEl = document.getElementById('dhStatusModalNotice');
    var pendingForm = null;

    function resetConfirm() {
        confirmBtn.disabled = false;
        confirmBtn.textContent = 'Confirm update';
        confirmBtn.classList.remove('d-none');
        if (noticeEl) { noticeEl.classList.add('d-none'); }
        modalEl.classList.remove('dh-status-modal-busy');
    }

    // Delegated so rows replaced by AJAX filters keep working.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !form.matches || !form.matches('form[data-status-form]')) { return; }
        event.preventDefault();
        if (confirmBtn.disabled || pendingForm) { return; }
        var select = form.querySelector('select[name="status"]');
        var label = select && select.selectedIndex >= 0
            ? select.options[select.selectedIndex].textContent.trim()
            : '';
        var current = form.getAttribute('data-current-status') || '';
        refEl.textContent = form.getAttribute('data-appointment-ref') || '-';
        statusEl.textContent = label || '-';
        pendingForm = form;
        resetConfirm();
        if (select && select.value === current) {
            if (noticeEl) { noticeEl.classList.remove('d-none'); }
            confirmBtn.classList.add('d-none');
        }
        modal.show();
    });

    Array.prototype.forEach.call(modalEl.querySelectorAll('[data-dh-status-cancel]'), function (button) {
        button.addEventListener('click', function () {
            if (confirmBtn.disabled) { return; }
            pendingForm = null;
            modal.hide();
        });
    });

    confirmBtn.addEventListener('click', function () {
        if (!pendingForm || confirmBtn.disabled || confirmBtn.classList.contains('d-none')) { return; }
        var form = pendingForm;
        confirmBtn.disabled = true;
        confirmBtn.textContent = 'Updating…';
        modalEl.classList.add('dh-status-modal-busy');
        Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"]'), function (button) {
            button.disabled = true;
        });
        // form.submit() bypasses the submit listener, so the modal is not shown twice.
        HTMLFormElement.prototype.submit.call(form);
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        if (confirmBtn.disabled) { return; }
        pendingForm = null;
        resetConfirm();
    });
})();
</script>
