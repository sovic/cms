function createLoader() {
    const loadingEl = document.createElement("div");
    document.body.append(loadingEl);
    loadingEl.classList.add("page-loader");
    loadingEl.innerHTML = `
        <span class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Probíhá zpracování…</span>
        </span>
    `;
}

function initTooltip() {
    let $tooltipEl = document.querySelectorAll("[data-bs-toggle='tooltip']");
    $tooltipEl.forEach((el) => {
        new bootstrap.Tooltip(el);
    });
}

function setCookie(name, value, days) {
    let expires = "";
    if (days) {
        let date = new Date();
        date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
        expires = "; expires=" + date.toUTCString();
    }
    document.cookie = name + "=" + (value || "") + expires + "; path=/";
}

function toggleScrollTop() {
    const btn = document.getElementById('back-to-top');
    if (!btn) {
        return;
    }

    const threshold = Number(btn.dataset.threshold) || 300;

    if (window.scrollY > threshold) {
        btn.classList.remove('d-none');
    } else {
        btn.classList.add('d-none');
    }
}

// Initialize binds on DOMContentLoaded
document.addEventListener('DOMContentLoaded', function () {
    createLoader();
    initTooltip();
    toggleScrollTop();

    // Copy to clipboard, see templates/admin/macros/clipboard.html.twig and docs/components/copy-button.
    // The copied text is the `data-clipboard-text` of the `.copy-to-clipboard-source` element, or else the text of the
    // `.copy-to-clipboard-target` element in the same `.copy-to-clipboard` wrapper.
    // Delegated, works for elements added later too.
    const clipboard = new ClipboardJS('.copy-to-clipboard-source', {
        text: function (source) {
            if (source.dataset.clipboardText !== undefined) {
                return source.dataset.clipboardText;
            }
            const target = source.closest('.copy-to-clipboard')?.querySelector('.copy-to-clipboard-target');

            return target ? target.textContent.trim() : '';
        }
    });

    clipboard.on('success', function (e) {
        const source = e.trigger;
        e.clearSelection();
        if (source.copyTimeout) {
            return;
        }

        // icon source: swap the icon for a check mark and the tooltip text, text source: replace the label
        const icon = source.querySelector('i.bi');
        const iconClass = icon ? [...icon.classList].find((c) => c.startsWith('bi-')) : null;
        const tooltip = bootstrap.Tooltip.getInstance(source);
        const label = source.innerHTML;
        if (iconClass) {
            icon.classList.replace(iconClass, 'bi-check2');
            tooltip?.setContent({'.tooltip-inner': 'Zkopírováno'});
        } else {
            source.innerHTML = 'Zkopírováno!';
        }

        source.copyTimeout = setTimeout(function () {
            if (iconClass) {
                icon.classList.replace('bi-check2', iconClass);
                tooltip?.setContent({'.tooltip-inner': source.getAttribute('data-bs-original-title') || source.getAttribute('aria-label') || ''});
            } else {
                source.innerHTML = label;
            }
            source.copyTimeout = null;
        }, 2000);
    });
});

window.addEventListener('scroll', toggleScrollTop, {passive: true});