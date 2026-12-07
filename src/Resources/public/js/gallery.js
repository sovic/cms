(function () {
    'use strict';

    function initGrid(grid) {
        const model = grid.dataset.model;
        const modelId = grid.dataset.modelId;
        const modelName = grid.dataset.modelName;
        const base = `/admin/api/${model}/${modelId}/gallery/${modelName}/item`;
        const url = (itemId, action) => `${base}/${itemId}/${action}`;
        // texts can be overridden per grid (e.g. compact attachments list)
        const deleteConfirm = grid.dataset.deleteConfirm || 'Opravdu chcete odebrat tento obrázek?';
        const deleteSuccess = grid.dataset.deleteSuccess || 'Obrázek byl odebrán.';

        function updateCountBadge(delta) {
            const badge = document.getElementById('gallery-count-badge-' + modelName);
            if (!badge) return;
            const current = (parseInt(badge.textContent, 10) || 0) + delta;
            badge.textContent = current;
            badge.classList.toggle('d-none', current <= 0);
        }

        grid.addEventListener('click', function (e) {
            const btn = e.target.closest('.js-gallery-delete');
            if (!btn) return;
            if (!confirm(deleteConfirm)) return;

            const itemId = btn.dataset.itemId;

            axios.post(url(itemId, 'delete'))
                .then(function (response) {
                    if (response.data.status === 'success') {
                        const col = document.getElementById('gallery-item-' + itemId);
                        if (col) col.remove();
                        updateCountBadge(-1);

                        if (grid.querySelectorAll('.gallery-item-col').length === 0) {
                            grid.querySelector('.gallery-grid-items').classList.add('d-none');
                            grid.querySelector('.gallery-grid-empty').classList.remove('d-none');
                        }

                        toastr.success(deleteSuccess);
                    } else {
                        toastr.error(response.data.data?.message || 'Nepodařilo se odebrat obrázek.');
                    }
                })
                .catch(function () {
                    toastr.error('Chyba při odebírání obrázku.');
                });
        });

        grid.addEventListener('click', function (e) {
            const btn = e.target.closest('.js-gallery-set-cover');
            if (!btn) return;

            const itemId = btn.dataset.itemId;

            axios.post(url(itemId, 'set-cover'))
                .then(function (response) {
                    if (response.data.status === 'success') {
                        grid.querySelectorAll('.js-gallery-set-cover').forEach(function (b) {
                            const id = b.dataset.itemId;
                            b.classList.remove('active');
                            b.closest('.card').classList.remove('border', 'border-primary');
                            document.getElementById('cover-badge-' + id)?.classList.add('d-none');
                            const icon = document.getElementById('cover-icon-' + id);
                            if (icon) {
                                icon.classList.replace('bi-star-fill', 'bi-star');
                            }
                        });

                        btn.classList.add('active');
                        btn.closest('.card').classList.add('border', 'border-primary');
                        document.getElementById('cover-badge-' + itemId)?.classList.remove('d-none');
                        const icon = document.getElementById('cover-icon-' + itemId);
                        if (icon) {
                            icon.classList.replace('bi-star', 'bi-star-fill');
                        }

                        toastr.success('Obálka byla nastavena.');
                    } else {
                        toastr.error(response.data.data?.message || 'Nepodařilo se nastavit obálku.');
                    }
                })
                .catch(function () {
                    toastr.error('Chyba při nastavení obálky.');
                });
        });

        grid.addEventListener('click', function (e) {
            const btnLeft = e.target.closest('.js-gallery-move-left');
            const btnRight = e.target.closest('.js-gallery-move-right');
            const btn = btnLeft || btnRight;
            if (!btn) return;

            const itemId = btn.dataset.itemId;
            const action = btnLeft ? 'move-left' : 'move-right';

            axios.post(url(itemId, action))
                .then(function (response) {
                    if (response.data.status === 'success') {
                        const col = document.getElementById('gallery-item-' + itemId);
                        const row = grid.querySelector('.gallery-grid-items');
                        if (btnLeft && col.previousElementSibling) {
                            row.insertBefore(col, col.previousElementSibling);
                        } else if (btnRight && col.nextElementSibling) {
                            row.insertBefore(col.nextElementSibling, col);
                        }
                    } else {
                        toastr.error(response.data.data?.message || 'Nepodařilo se přesunout obrázek.');
                    }
                })
                .catch(function () {
                    toastr.error('Chyba při přesouvání obrázku.');
                });
        });
    }

    // drag & drop ordering, full grids only: compact / simple views have no ordering
    function initSortable(grid) {
        if (grid.dataset.layout) return;
        const row = grid.querySelector('.gallery-grid-items');
        if (!row) return;

        const base = `/admin/api/${grid.dataset.model}/${grid.dataset.modelId}/gallery/${grid.dataset.modelName}/item`;
        const items = () => Array.from(row.querySelectorAll(':scope > .gallery-item-col'))
            .filter(col => !col.classList.contains('draggable-mirror'));

        // one instance per grid, items cannot be dragged to another gallery
        const sortable = new Sortable.default(row, {
            draggable: '.gallery-item-col',
            handle: '.js-gallery-drag-handle',
            mirror: {
                appendTo: 'body',
                constrainDimensions: true,
            },
        });

        sortable.on('sortable:stop', function (event) {
            const oldIndex = event.oldIndex;
            const newIndex = event.newIndex;
            if (oldIndex === newIndex) return;

            // originalSource is the real element, source is a temporary clone removed after the drop
            const col = event.dragEvent.originalSource;
            const itemId = col.id.replace('gallery-item-', '');

            axios.post(`${base}/${itemId}/move-to`, {position: newIndex})
                .then(function (response) {
                    if (response.data.status !== 'success') {
                        revert(col, oldIndex);
                        toastr.error(response.data.data?.message || 'Nepodařilo se přesunout obrázek.');
                    }
                })
                .catch(function () {
                    revert(col, oldIndex);
                    toastr.error('Chyba při přesouvání obrázku.');
                });
        });

        function revert(col, index) {
            const others = items().filter(c => c !== col);
            row.insertBefore(col, others[index] || null);
        }
    }

    // preview images start invisible and are revealed once loaded, a failed one keeps the placeholder;
    // load does not bubble, the capturing listener also covers items added later by upload.js
    function revealImage(img) {
        img.classList.remove('invisible');
    }

    document.addEventListener('load', function (e) {
        if (e.target instanceof HTMLImageElement && e.target.classList.contains('js-gallery-img')) {
            revealImage(e.target);
        }
    }, true);

    function init() {
        // images loaded before this script ran
        document.querySelectorAll('img.js-gallery-img').forEach(function (img) {
            if (img.complete && img.naturalWidth > 0) {
                revealImage(img);
            }
        });

        document.querySelectorAll('.gallery-grid').forEach(function (grid) {
            initGrid(grid);
            initSortable(grid);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
