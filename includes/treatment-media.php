<?php
/**
 * Denthub Dental Clinic - Shared treatment record media UI.
 *
 * Renders the Before/After image partitions and the Bootstrap modals used for
 * image preview/download and confirmed image removal. Modals are moved to
 * document.body before Bootstrap initializes, so they stay in the root stacking
 * context and never render behind their backdrop.
 */

/**
 * Render the Before and After image sections for one treatment record.
 */
function treatmentMediaGallery(array $images, bool $canDelete = false, string $serviceName = ''): string
{
    $groups = ['before' => [], 'after' => []];
    foreach ($images as $image) {
        $kind = ($image['image_kind'] ?? '') === 'after' ? 'after' : 'before';
        $groups[$kind][] = $image;
    }

    $html = '<div class="dh-tr-gallery">';
    foreach ($groups as $kind => $kindImages) {
        $kindLabel = $kind === 'after' ? 'After' : 'Before';
        $count = count($kindImages);
        $html .= '<section class="dh-tr-partition dh-tr-partition--' . $kind . '" aria-label="' . $kindLabel . ' images">';
        $html .= '<header class="dh-tr-partition-head">';
        $html .= '<span class="dh-tr-kind-badge dh-tr-kind-' . $kind . '">' . $kindLabel . '</span>';
        $html .= '<span class="dh-tr-partition-count">' . $count . ' image' . ($count === 1 ? '' : 's') . '</span>';
        $html .= '</header>';

        if (!$kindImages) {
            $html .= '<div class="dh-tr-empty"><i class="bi bi-image" aria-hidden="true"></i><span>No ' . strtolower($kindLabel) . ' images</span></div>';
        } else {
            $html .= '<div class="dh-tr-media-grid">';
            foreach ($kindImages as $image) {
                $id = (int)($image['image_id'] ?? 0);
                $url = '../api/treatment-image.php?id=' . $id;
                $download = $url . '&download=1';
                $title = $kindLabel . ' image' . ($serviceName !== '' ? ' — ' . $serviceName : '');
                $formId = 'dhTrDeleteForm' . $id;

                $html .= '<figure class="dh-tr-media-card">';
                $html .= '<button type="button" class="dh-tr-media-open" data-tr-view'
                    . ' data-src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-download="' . htmlspecialchars($download, ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-kind="' . htmlspecialchars($kindLabel, ENT_QUOTES, 'UTF-8') . '"'
                    . ' aria-label="View ' . strtolower($kindLabel) . ' image">';
                $html .= '<img src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" alt="' . $kindLabel . ' procedure image" loading="lazy">';
                $html .= '</button>';
                $html .= '<span class="dh-tr-kind-badge dh-tr-kind-' . $kind . '" aria-hidden="true">' . $kindLabel . '</span>';

                if ($canDelete && $id > 0) {
                    $html .= '<form method="POST" class="d-none" id="' . $formId . '" data-tr-delete-form>';
                    $html .= csrfField();
                    $html .= '<input type="hidden" name="treatment_action" value="delete_direct">';
                    $html .= '<input type="hidden" name="record_type" value="treatment_image">';
                    $html .= '<input type="hidden" name="record_id" value="' . $id . '">';
                    $html .= '</form>';
                    $html .= '<button type="button" class="dh-tr-media-remove" data-tr-remove'
                        . ' data-form="' . $formId . '"'
                        . ' data-kind="' . htmlspecialchars($kindLabel, ENT_QUOTES, 'UTF-8') . '"'
                        . ' data-thumb="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"'
                        . ' data-label="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '"'
                        . ' aria-label="Remove ' . strtolower($kindLabel) . ' image" title="Remove ' . strtolower($kindLabel) . ' image">';
                    $html .= '<i class="bi bi-x-lg" aria-hidden="true"></i>';
                    $html .= '</button>';
                }

                $html .= '</figure>';
            }
            $html .= '</div>';
        }
        $html .= '</section>';
    }
    $html .= '</div>';

    return $html;
}

/**
 * Render the shared image viewer modal, optional removal modal, and their script.
 * Only one instance is printed per request.
 */
function treatmentMediaAssets(bool $includeRemoveModal = true): string
{
    static $printed = false;
    if ($printed) {
        return '';
    }
    $printed = true;

    ob_start();
    ?>
<div class="modal fade dh-media-modal" id="dhTrImageViewerModal" tabindex="-1" aria-labelledby="dhTrViewerTitle" aria-hidden="true" data-bs-backdrop="true" data-bs-keyboard="true">
    <div class="modal-dialog modal-dialog-centered modal-xl dh-tr-viewer-dialog">
        <div class="modal-content dh-tr-viewer-content">
            <div class="modal-header">
                <h5 class="modal-title" id="dhTrViewerTitle"><i class="bi bi-image me-2"></i>Image preview</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body dh-tr-viewer-body">
                <img id="dhTrViewerImg" src="" alt="" class="dh-tr-viewer-img">
            </div>
            <div class="modal-footer dh-tr-viewer-footer">
                <span class="dh-tr-viewer-caption" id="dhTrViewerCaption"></span>
                <div class="dh-tr-viewer-actions">
                    <a class="btn btn-primary" id="dhTrViewerDownload" href="#" download><i class="bi bi-download me-1"></i>Download</a>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>
<?php if ($includeRemoveModal): ?>
<div class="modal fade dh-media-modal" id="dhTrRemoveModal" tabindex="-1" aria-labelledby="dhTrRemoveTitle" aria-hidden="true" data-bs-backdrop="true" data-bs-keyboard="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="dhTrRemoveTitle"><i class="bi bi-trash me-2"></i>Remove image</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Remove this <strong id="dhTrRemoveKind">Before</strong> image from the treatment record?</p>
                <div class="dh-tr-remove-preview">
                    <img id="dhTrRemoveThumb" src="" alt="Image to remove">
                </div>
                <p class="text-muted small mb-0">The image will be removed from the treatment record, but it stays in the audit history.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="dhTrRemoveConfirm">Confirm removal</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<script>
(function () {
    if (window.__dhTreatmentMediaReady) { return; }
    window.__dhTreatmentMediaReady = true;

    function init() {
        if (!window.bootstrap || !window.bootstrap.Modal) { return; }
        var viewerEl = document.getElementById('dhTrImageViewerModal');
        if (!viewerEl) { return; }
        var removeEl = document.getElementById('dhTrRemoveModal');

        // Keep both dialogs at the root stacking context, above the backdrop.
        [viewerEl, removeEl].forEach(function (el) {
            if (el && el.parentNode !== document.body) {
                document.body.appendChild(el);
            }
        });

        var viewerModal = bootstrap.Modal.getOrCreateInstance(viewerEl);
        var removeModal = removeEl ? bootstrap.Modal.getOrCreateInstance(removeEl) : null;
        var viewerImg = document.getElementById('dhTrViewerImg');
        var viewerTitle = document.getElementById('dhTrViewerTitle');
        var viewerCaption = document.getElementById('dhTrViewerCaption');
        var viewerDownload = document.getElementById('dhTrViewerDownload');
        var removeKind = document.getElementById('dhTrRemoveKind');
        var removeThumb = document.getElementById('dhTrRemoveThumb');
        var removeConfirm = document.getElementById('dhTrRemoveConfirm');
        var pendingForm = null;
        var removing = false;

        function resetRemove() {
            pendingForm = null;
            removing = false;
            if (removeConfirm) {
                removeConfirm.disabled = false;
                removeConfirm.textContent = 'Confirm removal';
            }
            if (removeThumb) { removeThumb.removeAttribute('src'); }
            if (removeEl) { removeEl.classList.remove('dh-media-modal-busy'); }
        }

        function openViewer(button) {
            var src = button.getAttribute('data-src') || '';
            if (!src) { return; }
            var kind = button.getAttribute('data-kind') || 'Image';
            if (viewerImg) {
                viewerImg.src = src;
                viewerImg.alt = kind + ' procedure image';
            }
            if (viewerTitle) {
                viewerTitle.textContent = button.getAttribute('data-title') || (kind + ' image');
            }
            if (viewerCaption) {
                viewerCaption.textContent = kind + ' image';
            }
            if (viewerDownload) {
                viewerDownload.href = button.getAttribute('data-download') || src;
            }
            if (removeModal && removeEl && removeEl.classList.contains('show')) {
                removeModal.hide();
            }
            viewerModal.show();
        }

        function openRemove(button) {
            if (!removeModal || !removeEl) { return; }
            var form = document.getElementById(button.getAttribute('data-form') || '');
            if (!form) { return; }
            pendingForm = form;
            if (removeKind) {
                removeKind.textContent = button.getAttribute('data-kind') || 'Before';
            }
            if (removeThumb) {
                removeThumb.src = button.getAttribute('data-thumb') || '';
                removeThumb.alt = (button.getAttribute('data-label') || 'Selected image');
            }
            if (removeConfirm) {
                removeConfirm.disabled = false;
                removeConfirm.textContent = 'Confirm removal';
            }
            removing = false;
            if (viewerEl.classList.contains('show')) {
                viewerModal.hide();
            }
            removeModal.show();
        }

        document.addEventListener('click', function (event) {
            var target = event.target;
            if (!target || !target.closest) { return; }
            var viewButton = target.closest('[data-tr-view]');
            if (viewButton) {
                event.preventDefault();
                openViewer(viewButton);
                return;
            }
            var removeButton = target.closest('[data-tr-remove]');
            if (removeButton) {
                event.preventDefault();
                event.stopPropagation();
                openRemove(removeButton);
            }
        });

        if (removeConfirm) {
            removeConfirm.addEventListener('click', function () {
                if (!pendingForm || removing || removeConfirm.disabled) { return; }
                removing = true;
                removeConfirm.disabled = true;
                removeConfirm.textContent = 'Removing…';
                if (removeEl) { removeEl.classList.add('dh-media-modal-busy'); }
                var form = pendingForm;
                Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"]'), function (btn) {
                    btn.disabled = true;
                });
                if (form.requestSubmit) {
                    form.requestSubmit();
                } else {
                    HTMLFormElement.prototype.submit.call(form);
                }
            });
        }

        viewerEl.addEventListener('hidden.bs.modal', function () {
            if (viewerImg) { viewerImg.removeAttribute('src'); }
            if (viewerDownload) { viewerDownload.removeAttribute('href'); }
        });

        if (removeEl) {
            removeEl.addEventListener('hide.bs.modal', function (event) {
                if (removing) { event.preventDefault(); }
            });
            removeEl.addEventListener('hidden.bs.modal', function () {
                resetRemove();
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
</script>
    <?php
    return (string)ob_get_clean();
}
