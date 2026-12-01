(function () {
    'use strict';

    /** Client side timeout, must be longer than the nginx/PHP chain so the server error arrives first. */
    const REQUEST_TIMEOUT = 250000;

    /** Preview document styles, same as the email preview on the email list (admin/email/preview.html.twig). */
    const PREVIEW_STYLE = 'body{background:#fff;color:#181c32;font-family:\'Helvetica Neue\',Helvetica,Arial,sans-serif;'
        + 'font-size:16px;line-height:1.5;margin:0;padding:24px;}.email-preview{margin:0 auto;max-width:600px;}'
        + 'img{height:auto;max-width:100%;}';

    /**
     * Stateless chat: the conversation lives in the page only, every request sends the unsaved form values
     * and the last proposed body (until it is inserted into the editor).
     *
     * @param {HTMLElement} drawer
     */
    function AiEmailAssistant(drawer) {
        this.drawer = drawer;
        this.url = drawer.dataset.url;
        this.editorId = drawer.dataset.editorId;
        this.nameInput = document.querySelector(drawer.dataset.nameInput);
        this.subjectInput = document.querySelector(drawer.dataset.subjectInput);
        this.settingsUrl = drawer.dataset.settingsUrl;
        this.messages = drawer.querySelector('#ai-email-messages');
        this.empty = drawer.querySelector('#ai-email-empty');
        this.input = drawer.querySelector('#ai-email-input');
        this.sendButton = drawer.querySelector('#ai-email-send');
        this.resetButton = drawer.querySelector('#ai-email-reset');
        this.template = drawer.querySelector('#ai-email-message-tpl');
        /** @type {Object<string, {html: (string|null), subject: (string|null)}>} */
        this.answers = {};
        /** @type {string|null} body of the last answer, until it is inserted into the editor */
        this.lastDraft = null;
        this.busy = false;
        this.nextId = 0;
    }

    AiEmailAssistant.prototype.init = function () {
        const self = this;
        const toggle = document.getElementById('ai-email-assistant-toggle');
        if (toggle) {
            toggle.addEventListener('click', function () {
                setTimeout(function () {
                    self.input.focus();
                }, 300);
            });
        }

        this.sendButton.addEventListener('click', function () {
            self.send();
        });
        this.input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                event.preventDefault();
                self.send();
            }
        });
        this.resetButton.addEventListener('click', function () {
            self.reset();
        });
        this.messages.addEventListener('click', function (event) {
            const button = event.target.closest('[data-ai-action]');
            if (button) {
                const message = button.closest('.ai-message');
                self.apply(button.dataset.aiAction, self.answers[message.dataset.messageId]);
            }
        });
    };

    AiEmailAssistant.prototype.getEditor = function () {
        return window.tinymce ? tinymce.get(this.editorId) : null;
    };

    AiEmailAssistant.prototype.send = function () {
        const text = this.input.value.trim();
        if (text === '' || this.busy) {
            return;
        }

        const editor = this.getEditor();
        const self = this;

        this.setBusy(true);
        const pending = this.renderMessage({role: 'user', content: text});
        this.scrollDown();

        axios.post(this.url, {
            message: text,
            name: this.nameInput ? this.nameInput.value : null,
            subject: this.subjectInput ? this.subjectInput.value : null,
            current_content: editor ? editor.getContent() : null,
            last_draft: this.lastDraft,
        }, {
            timeout: REQUEST_TIMEOUT,
        }).then(function (response) {
            const payload = response.data;
            if (!payload || payload.status !== 'success') {
                throw {response: {data: payload}};
            }
            self.input.value = '';
            if (payload.data.html) {
                self.lastDraft = payload.data.html;
            }
            self.renderMessage({
                role: 'assistant',
                content: payload.data.reply,
                html: payload.data.html,
                previewHtml: payload.data.preview_html,
                subject: payload.data.subject,
            });
            self.scrollDown();
            self.setBusy(false);
        }).catch(function (error) {
            // keep the text in the input for another try
            pending.remove();
            self.setBusy(false);
            self.showError(error && error.response ? error.response.data : null);
        });
    };

    AiEmailAssistant.prototype.reset = function () {
        if (this.busy) {
            return;
        }
        this.messages.querySelectorAll('.ai-message').forEach(function (element) {
            element.remove();
        });
        this.answers = {};
        this.lastDraft = null;
        this.empty.hidden = false;
        this.input.focus();
    };

    /**
     * @param {{role: string, content: string, html: (string|null|undefined), previewHtml: (string|null|undefined), subject: (string|null|undefined)}} message
     * @returns {HTMLElement}
     */
    AiEmailAssistant.prototype.renderMessage = function (message) {
        const fragment = this.template.content.cloneNode(true);
        const element = fragment.querySelector('.ai-message');
        const isUser = message.role === 'user';
        const id = String(++this.nextId);

        element.dataset.messageId = id;

        const role = element.querySelector('.js-ai-role');
        role.textContent = isUser ? 'Vy' : 'Asistent';
        role.classList.add(isUser ? 'badge-light-primary' : 'badge-light-success');

        const text = element.querySelector('.js-ai-text');
        text.textContent = message.content;
        text.classList.add(isUser ? 'bg-light-primary' : 'bg-light');

        if (!isUser) {
            this.answers[id] = {html: message.html || null, subject: message.subject || null};

            if (message.subject) {
                const subject = element.querySelector('.js-ai-subject');
                subject.querySelector('.js-ai-subject-text').textContent = message.subject;
                subject.hidden = false;
            }

            if (message.html) {
                const preview = element.querySelector('.js-ai-preview');
                const frame = preview.querySelector('iframe');
                this.autoSize(frame);
                frame.srcdoc = this.buildPreviewDocument(message.previewHtml || message.html);
                preview.hidden = false;
            }
        }

        this.empty.hidden = true;
        this.messages.appendChild(fragment);

        return element;
    };

    /**
     * @param {string} html email body formatted by the email theme
     * @returns {string}
     */
    AiEmailAssistant.prototype.buildPreviewDocument = function (html) {
        const doc = document.implementation.createHTMLDocument('');

        const meta = doc.createElement('meta');
        meta.setAttribute('charset', 'utf-8');
        doc.head.appendChild(meta);

        const base = doc.createElement('base');
        base.target = '_blank';
        doc.head.appendChild(base);

        const style = doc.createElement('style');
        style.textContent = PREVIEW_STYLE;
        doc.head.appendChild(style);

        const wrapper = doc.createElement('div');
        wrapper.className = 'email-preview';
        wrapper.innerHTML = html;
        doc.body.appendChild(wrapper);

        return '<!doctype html>' + doc.documentElement.outerHTML;
    };

    /**
     * @param {HTMLIFrameElement} frame
     */
    AiEmailAssistant.prototype.autoSize = function (frame) {
        const resize = function () {
            try {
                const body = frame.contentDocument ? frame.contentDocument.body : null;
                if (!body) {
                    return;
                }
                const height = Math.max(body.scrollHeight, body.offsetHeight);
                frame.style.height = Math.min(Math.max(height + 24, 160), 900) + 'px';
            } catch (e) {
                // preview is not readable, keep the default height
            }
        };

        frame.addEventListener('load', function () {
            resize();
            // images may still be loading and change the height
            setTimeout(resize, 400);
            setTimeout(resize, 1500);
        });
    };

    /**
     * @param {string} action
     * @param {{html: (string|null), subject: (string|null)}|undefined} answer
     */
    AiEmailAssistant.prototype.apply = function (action, answer) {
        if (!answer) {
            return;
        }

        if (action === 'subject') {
            if (!answer.subject || !this.subjectInput) {
                return;
            }
            this.subjectInput.value = answer.subject;
            this.subjectInput.dispatchEvent(new Event('input', {bubbles: true}));
            toastr.success('Předmět použit, nezapomeňte šablonu uložit.');
            return;
        }

        const html = answer.html;
        if (!html) {
            return;
        }

        if (action === 'copy') {
            navigator.clipboard.writeText(html).then(function () {
                toastr.success('HTML zkopírováno do schránky.');
            });
            return;
        }

        const editor = this.getEditor();
        if (!editor) {
            toastr.error('Editor obsahu nebyl nalezen.');
            return;
        }

        if (action === 'replace') {
            if (editor.getContent().trim() !== '' && !confirm('Nahradit celý text e-mailu? Změnu lze vrátit tlačítkem Zpět v editoru.')) {
                return;
            }
            editor.undoManager.transact(function () {
                editor.setContent(html);
            });
        } else if (action === 'insert') {
            editor.undoManager.transact(function () {
                editor.insertContent(html);
            });
        } else {
            return;
        }

        // the proposal is in the editor now, next requests work with the editor content
        this.lastDraft = null;
        editor.setDirty(true);
        editor.save();
        toastr.success('Text vložen do editoru, nezapomeňte šablonu uložit.');
    };

    /**
     * @param {object|null} payload JSend fail/error payload
     */
    AiEmailAssistant.prototype.showError = function (payload) {
        let message = 'Chyba AI asistenta, zkuste to prosím znovu.';
        if (payload && payload.data && payload.data.message) {
            message = payload.data.message;
        } else if (payload && payload.message) {
            message = payload.message;
        }

        if (payload && payload.data && payload.data.settings_url) {
            toastr.error(message + ' <a href="' + this.settingsUrl + '" class="fw-bold text-white text-decoration-underline">Otevřít nastavení</a>', '', {
                escapeHtml: false,
                timeOut: 10000,
            });
            return;
        }

        toastr.error(message);
    };

    AiEmailAssistant.prototype.setBusy = function (busy) {
        this.busy = busy;
        this.input.disabled = busy;
        this.sendButton.disabled = busy;
        this.resetButton.disabled = busy;
        if (busy) {
            this.sendButton.setAttribute('data-kt-indicator', 'on');
        } else {
            this.sendButton.removeAttribute('data-kt-indicator');
            this.input.focus();
        }
    };

    AiEmailAssistant.prototype.scrollDown = function () {
        this.messages.scrollTop = this.messages.scrollHeight;
    };

    function init() {
        const drawer = document.getElementById('kt-drawer-ai-email');
        if (drawer) {
            new AiEmailAssistant(drawer).init();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
