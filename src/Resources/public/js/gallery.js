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

    // "Optimalizovat obrázky": asks for confirmation (originals are overwritten), then posts batches until none is left
    function initOptimizer(grid) {
        const btn = grid.querySelector('.js-gallery-optimize');
        if (!btn) return;
        const label = btn.querySelector('.js-gallery-optimize-label');
        const defaultLabel = label.textContent;
        let running = false;

        function plural(n, one, few, many) {
            if (n === 1) return one;
            return n >= 2 && n <= 4 ? few : many;
        }

        function formatBytes(bytes) {
            if (bytes >= 1024 * 1024) return (bytes / 1024 / 1024).toFixed(1).replace('.', ',') + ' MB';
            if (bytes >= 1024) return Math.round(bytes / 1024) + ' kB';
            return bytes + ' B';
        }

        function onBeforeUnload(e) {
            e.preventDefault();
            e.returnValue = '';
        }

        // new dimensions, preview reloaded (same URL, the browser would keep the cached original)
        function updateItem(item) {
            const dims = document.getElementById('gallery-item-dims-' + item.id);
            if (dims && item.width && item.height) {
                dims.textContent = `${item.width} × ${item.height} px`;
            }
            const img = grid.querySelector(`#gallery-item-${item.id} img.js-gallery-img`);
            if (img) {
                const src = img.getAttribute('src').replace(/([?&])v=\d+&?/, '$1').replace(/[?&]$/, '');
                img.setAttribute('src', src + (src.includes('?') ? '&' : '?') + 'v=' + Date.now());
            }
        }

        function errorMessage(error, fallback) {
            return error?.response?.data?.data?.message || fallback;
        }

        btn.addEventListener('click', async function () {
            if (running) return;

            let status;
            try {
                const response = await axios.get(btn.dataset.statusUrl);
                status = response.data.data;
            } catch (error) {
                toastr.error(errorMessage(error, 'Nepodařilo se načíst stav optimalizace.'));
                return;
            }

            if (!status.pending) {
                toastr.info('Všechny obrázky jsou již optimalizované.');
                return;
            }

            const missingTools = Object.keys(status.tools).filter(tool => !status.tools[tool]);
            let question = `Optimalizovat ${status.pending} ${plural(status.pending, 'obrázek', 'obrázky', 'obrázků')}?\n\n`
                + `Obrázky větší než ${status.max_width} × ${status.max_height} px se zmenší a všechny se znovu zkomprimují. `
                + 'Původní soubory budou přepsány, změnu nelze vrátit.\n\n'
                + `EXIF (autor, copyright, fotoaparát): ${status.keep_exif ? 'zachovat' : 'odstranit'}.`;
            if (missingTools.length) {
                question += `\n\nNenainstalované nástroje (${missingTools.join(', ')}), komprese bude slabší.`;
            }
            if (!confirm(question)) return;

            running = true;
            btn.disabled = true;
            window.addEventListener('beforeunload', onBeforeUnload);

            const total = status.pending;
            let done = 0;
            let optimized = 0;
            let failed = 0;
            let saved = 0;
            let afterId = null;
            try {
                while (true) {
                    label.textContent = `Optimalizuji… ${done} / ${Math.max(done, total)}`;
                    const response = await axios.post(btn.dataset.url, {after_id: afterId});
                    if (response.data.status !== 'success') {
                        toastr.error(response.data.data?.message || 'Optimalizace se nezdařila.');
                        break;
                    }

                    const data = response.data.data;
                    data.items.filter(item => item.status === 'optimized').forEach(updateItem);
                    done += data.items.length;
                    optimized += data.optimized;
                    failed += data.failed;
                    saved += data.saved_bytes;
                    afterId = data.last_id;

                    if (data.items.length === 0 || data.pending === 0) {
                        toastr.success(`Optimalizováno ${optimized} z ${done} ${plural(done, 'obrázku', 'obrázků', 'obrázků')}, ušetřeno ${formatBytes(saved)}.`);
                        break;
                    }
                }
            } catch (error) {
                toastr.error(errorMessage(error, 'Chyba při optimalizaci obrázků.'));
            } finally {
                if (failed > 0) {
                    toastr.warning(`${failed} ${plural(failed, 'obrázek', 'obrázky', 'obrázků')} se nepodařilo optimalizovat, podrobnosti jsou v logu.`);
                }
                running = false;
                btn.disabled = false;
                label.textContent = defaultLabel;
                window.removeEventListener('beforeunload', onBeforeUnload);
            }
        });
    }

    // "Přegenerovat náhledy": recreates the thumbnails of all images in batches, the previews switch to the new ones
    function initThumbs(grid) {
        const btn = grid.querySelector('.js-gallery-thumbs');
        if (!btn) return;
        const label = btn.querySelector('.js-gallery-thumbs-label');
        const defaultLabel = label.textContent;
        let running = false;

        function plural(n, one, few, many) {
            if (n === 1) return one;
            return n >= 2 && n <= 4 ? few : many;
        }

        // thumbnail URL = file URL with '_thumb' before the extension (GalleryUtils::getThumbPath()),
        // reloaded with ?v= (the URL may not change and the browser would keep the cached thumbnail)
        function updateItem(item) {
            const img = grid.querySelector(`#gallery-item-${item.id} img.js-gallery-img`);
            if (!img) return;
            let src = img.getAttribute('src').replace(/([?&])v=\d+&?/, '$1').replace(/[?&]$/, '');
            const [path, query] = src.split('?');
            const thumbPath = /_thumb(\.[^./]+)?$/.test(path) ? path : path.replace(/(\.[^./]+)?$/, '_thumb$1');
            src = thumbPath + (query ? '?' + query : '');
            img.setAttribute('src', src + (src.includes('?') ? '&' : '?') + 'v=' + Date.now());
        }

        btn.addEventListener('click', async function () {
            if (running) return;

            const total = grid.querySelectorAll('img.js-gallery-img').length;
            if (!total) {
                toastr.info('Galerie neobsahuje žádné obrázky.');
                return;
            }
            if (!confirm(`Přegenerovat náhledy ${total} ${plural(total, 'obrázku', 'obrázků', 'obrázků')}?`)) return;

            running = true;
            btn.disabled = true;

            let done = 0;
            let generated = 0;
            let failed = 0;
            let afterId = null;
            try {
                while (true) {
                    label.textContent = `Generuji náhledy… ${done} / ${Math.max(done, total)}`;
                    const response = await axios.post(btn.dataset.url, {after_id: afterId});
                    if (response.data.status !== 'success') {
                        toastr.error(response.data.data?.message || 'Generování náhledů se nezdařilo.');
                        break;
                    }

                    const data = response.data.data;
                    data.items.filter(item => item.status === 'generated').forEach(updateItem);
                    done += data.items.length;
                    generated += data.generated;
                    failed += data.failed;
                    afterId = data.last_id;

                    if (data.items.length === 0 || data.pending === 0) {
                        toastr.success(`Vygenerováno ${generated} ${plural(generated, 'náhled', 'náhledy', 'náhledů')}.`);
                        break;
                    }
                }
            } catch (error) {
                toastr.error(error?.response?.data?.data?.message || 'Chyba při generování náhledů.');
            } finally {
                if (failed > 0) {
                    toastr.warning(`${failed} ${plural(failed, 'náhled', 'náhledy', 'náhledů')} se nepodařilo vytvořit, podrobnosti jsou v logu.`);
                }
                running = false;
                btn.disabled = false;
                label.textContent = defaultLabel;
            }
        });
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
            initOptimizer(grid);
            initThumbs(grid);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
