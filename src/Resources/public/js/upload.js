(function () {
    'use strict';

    function buildPreviewHtml(item) {
        if (item.is_image) {
            return `
                <a class="d-block overlay" data-fslightbox="lightbox-basic" href="${item.big}">
                    <div class="overlay-wrapper ratio ratio-4x3 rounded overflow-hidden bg-light">
                        <div class="d-flex align-items-center justify-content-center">
                            <i class="bi bi-image text-gray-400 fs-3x"></i>
                        </div>
                        <img src="${item.small}" alt="${item.name}" loading="lazy" class="invisible js-gallery-img" style="object-fit: cover;">
                    </div>
                    <div class="overlay-layer card-rounded bg-dark bg-opacity-25 shadow">
                        <i class="bi bi-eye-fill text-white fs-3x"></i>
                    </div>
                </a>`;
        }

        const filename = item.name + (item.extension ? '.' + item.extension : '');
        return `
                <a class="d-block overlay" href="${item.full}" target="_blank" rel="noopener" download="${filename}" title="Stáhnout">
                    <div class="overlay-wrapper ratio ratio-4x3 rounded overflow-hidden bg-light">
                        <div class="d-flex flex-column align-items-center justify-content-center">
                            <i class="bi bi-file-earmark-text text-gray-400 fs-3x"></i>
                            ${item.extension ? `<span class="fs-7 fw-bold text-gray-500 text-uppercase mt-2">${item.extension}</span>` : ''}
                        </div>
                    </div>
                    <div class="overlay-layer card-rounded bg-dark bg-opacity-25 shadow">
                        <i class="bi bi-download text-white fs-3x"></i>
                    </div>
                </a>`;
    }

    // simple card of gallery.html.twig (simple: true), keep in sync: delete control only
    function buildSimpleGalleryItemHtml(item) {
        const filename = escapeHtml(item.name + (item.extension ? '.' + item.extension : ''));
        return `
<div class="col-4 col-md-3 col-lg-2 gallery-item-col" id="gallery-item-${item.id}">
    <div class="card card-flush shadow-sm h-100" data-item-id="${item.id}">
        <div class="card-body p-2 d-flex flex-column">
            <div class="position-relative mb-2">
                ${buildPreviewHtml(item)}
                <button type="button" class="btn btn-icon btn-sm btn-color-white bg-dark bg-opacity-25 position-absolute top-0 end-0 m-1 js-gallery-delete" data-item-id="${item.id}" title="Odebrat">
                    <i class="bi bi-x-lg fs-6"></i>
                </button>
            </div>
            <div class="fs-8 text-gray-600 text-truncate" title="${filename}">${filename}</div>
        </div>
    </div>
</div>`;
    }

    function buildGalleryItemHtml(item) {
        const isCover = !!item.is_cover;
        return `
<div class="col-6 col-md-4 col-lg-3 gallery-item-col" id="gallery-item-${item.id}">
    <div class="card card-flush shadow-sm h-100 ${isCover ? 'border border-primary' : ''}" data-item-id="${item.id}">
        <div class="card-body p-3 d-flex flex-column">
            <div class="position-relative mb-3">
                ${buildPreviewHtml(item)}
                ${item.is_image ? `<span class="badge badge-primary position-absolute top-0 start-0 m-1 ${isCover ? '' : 'd-none'}" id="cover-badge-${item.id}">Titulní</span>` : ''}
                <button type="button" class="btn btn-icon btn-sm btn-color-white bg-dark bg-opacity-25 position-absolute top-0 end-0 m-1 js-gallery-delete" data-item-id="${item.id}" title="Odebrat">
                    <i class="bi bi-x-lg fs-6"></i>
                </button>
            </div>
            <div class="fs-8 text-gray-600 mb-2 text-truncate" title="${item.name}">${item.name}${item.extension ? '.' + item.extension : ''}</div>
            ${item.width && item.height ? `<div class="fs-8 text-gray-500 mb-3" id="gallery-item-dims-${item.id}">${item.width} × ${item.height} px</div>` : ''}
            <div class="mt-auto d-flex gap-1">
                ${item.is_image ? `<button type="button" class="btn btn-icon btn-sm btn-light-primary js-gallery-set-cover ${isCover ? 'active' : ''}" data-item-id="${item.id}" title="Nastavit jako titulní obrázek">
                    <i class="bi bi-star${isCover ? '-fill' : ''}" id="cover-icon-${item.id}"></i>
                </button>` : ''}
                <button type="button" class="btn btn-icon btn-sm btn-light js-gallery-move-left" data-item-id="${item.id}" title="Posunout doleva">
                    <i class="bi bi-chevron-left"></i>
                </button>
                <button type="button" class="btn btn-icon btn-sm btn-light js-gallery-move-right" data-item-id="${item.id}" title="Posunout doprava">
                    <i class="bi bi-chevron-right"></i>
                </button>
                <span class="btn btn-icon btn-sm btn-light ms-auto js-gallery-drag-handle" style="cursor: grab;" title="Přetažením přesunout">
                    <i class="bi bi-grip-vertical"></i>
                </span>
            </div>
        </div>
    </div>
</div>`;
    }

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML.replace(/"/g, '&quot;');
    }

    function formatFileSize(size) {
        if (!size) return '';
        const units = [[1 << 30, 'GB'], [1 << 20, 'MB'], [1 << 10, 'KB']];
        for (const [limit, unit] of units) {
            if (size >= limit) return (size / limit).toFixed(2) + ' ' + unit;
        }
        return size + ' bytes';
    }

    // chip of gallery-compact.html.twig, keep in sync
    function buildCompactItemHtml(item) {
        const filename = escapeHtml(item.name + (item.extension ? '.' + item.extension : ''));
        const icon = item.is_image ? 'bi-file-earmark-image' : (item.extension === 'pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark');
        const size = formatFileSize(item.filesize);
        return `
<div class="gallery-item-col gallery-chip d-inline-flex align-items-center gap-1 border border-gray-300 rounded ps-2 pe-1 py-1" id="gallery-item-${item.id}">
    <i class="bi ${icon} fs-6 text-gray-500"></i>
    <a class="text-truncate text-gray-800 text-hover-primary fs-7" href="${escapeHtml(item.full)}" target="_blank" rel="noopener" title="${filename}">${filename}</a>
    ${size ? `<span class="fs-8 text-gray-500 text-nowrap">${size}</span>` : ''}
    <button type="button" class="btn btn-icon btn-sm btn-active-light-danger w-20px h-20px js-gallery-delete" data-item-id="${item.id}" title="Odebrat">
        <i class="bi bi-x fs-5"></i>
    </button>
</div>`;
    }

    function initDropzone(container) {
        const model = container.dataset.model;
        const modelId = container.dataset.modelId;
        const galleryName = container.dataset.galleryName;
        const maxFiles = parseInt(container.dataset.maxFiles, 10) || 25;
        const form = container.querySelector('.dropzone');

        if (!form || !model || !modelId || !galleryName) {
            return;
        }

        const grid = document.querySelector('.gallery-grid[data-model="' + model + '"][data-model-id="' + modelId + '"][data-model-name="' + galleryName + '"]');

        // gallery limits (GalleryConfig), the upload API checks them again
        const maxFileSize = parseInt(container.dataset.maxFileSize, 10) || 32 * 1024 * 1024;
        const maxTotal = parseInt(container.dataset.maxTotal, 10) || null;
        const acceptedFiles = container.dataset.acceptedFiles || null;

        // position of each file in the gallery in the drop order, sent with the upload (sequence) and used to place
        // its card; parallel uploads finish in any order. A new batch starts after the items in the grid.
        let nextPosition = 0;

        // card in the order of the positions, after the items rendered by the page (no position)
        function insertCard(itemsRow, html, position) {
            const template = document.createElement('template');
            template.innerHTML = html.trim();
            const card = template.content.firstElementChild;
            card.dataset.uploadPosition = position;
            const next = Array.from(itemsRow.querySelectorAll(':scope > [data-upload-position]'))
                .find(el => parseInt(el.dataset.uploadPosition, 10) > position);
            itemsRow.insertBefore(card, next || null);
        }

        new Dropzone(form, {
            url: '/admin/api/upload',
            paramName: 'file',
            maxFiles: maxFiles,
            maxFilesize: maxFileSize / (1024 * 1024), // MB
            acceptedFiles: acceptedFiles,
            parallelUploads: 2,
            dictFileTooBig: 'Soubor je příliš velký ({{filesize}} MB), maximální velikost je {{maxFilesize}} MB.',
            dictInvalidFileType: 'Tento typ souboru nelze do galerie nahrát, povoleny jsou pouze obrázky.',
            dictMaxFilesExceeded: 'Najednou lze nahrát nejvýše {{maxFiles}} souborů.',
            accept: function (file, done) {
                if (maxTotal !== null) {
                    // items already in the gallery + files accepted and still uploading in this dropzone
                    const current = grid ? grid.querySelectorAll('.gallery-item-col').length : 0;
                    if (current + this.getAcceptedFiles().length >= maxTotal) {
                        done('Galerie je plná, obsahuje nejvýše ' + maxTotal + ' souborů.');
                        return;
                    }
                }
                done();
            },
            init: function () {
                this.on('addedfile', function (file) {
                    // the file itself is already listed, it is the only one => no upload of a previous batch running
                    if (this.files.length === 1) {
                        nextPosition = grid ? grid.querySelectorAll('.gallery-item-col').length : 0;
                    }
                    file.uploadPosition = nextPosition++;
                });
                this.on('sending', function (file, xhr, formData) {
                    formData.append('position', file.uploadPosition);
                });
            },
            addRemoveLinks: false,
            autoProcessQueue: true,
            params: {
                model: model,
                model_id: modelId,
                gallery_name: galleryName,
            },
            success: function (file, response) {
                if (response.status === 'success' && response.data && response.data.item) {
                    const item = response.data.item;

                    if (grid) {
                        const itemsRow = grid.querySelector('.gallery-grid-items');
                        const emptyState = grid.querySelector('.gallery-grid-empty');

                        if (itemsRow) {
                            const builders = {compact: buildCompactItemHtml, simple: buildSimpleGalleryItemHtml};
                            const html = (builders[grid.dataset.layout] || buildGalleryItemHtml)(item);
                            insertCard(itemsRow, html, file.uploadPosition);
                            itemsRow.classList.remove('d-none');
                        }
                        if (emptyState) {
                            emptyState.classList.add('d-none');
                        }

                        const badge = document.getElementById('gallery-count-badge-' + galleryName);
                        if (badge) {
                            const current = (parseInt(badge.textContent, 10) || 0) + 1;
                            badge.textContent = current;
                            badge.classList.remove('d-none');
                        }
                    }

                    this.removeFile(file);
                } else {
                    const message = response.data && response.data.message ? response.data.message : 'Nahrání selhalo.';
                    toastr.error(message);
                }
            },
            error: function (file, message) {
                const text = typeof message === 'string' ? message : (message.data && message.data.message ? message.data.message : 'Chyba při nahrávání.');
                toastr.error(text);
                this.removeFile(file);
            },
        });
    }

    function init() {
        document.querySelectorAll('.gallery-upload').forEach(initDropzone);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
