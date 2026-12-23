/*
 * Area di testo delle note e descrizioni (resources/views/components/mention-textarea.blade.php):
 * suggerimenti «@utente», barra di formattazione Markdown, anteprima e
 * immagini incollate (caricate come allegati).
 */
document.addEventListener('alpine:init', () => {
    // Stessi caratteri riconosciuti come menzione da TextFormatter.
    const MENTION = /(^|[^\w@])@([\p{L}\p{N}_.\-]*)$/u;

    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    window.Alpine.data('mentionInput', ({ url, project = null, previewUrl = null, uploadUrl = null, attachmentsModel = null }) => ({
        tab: 'write',
        previewHtml: '',
        previewLoading: false,
        uploading: 0,
        uploadError: '',
        open: false,
        items: [],
        active: 0,
        start: 0,
        query: '',
        top: 0,
        left: 0,
        timer: null,
        request: 0,

        get input() {
            return this.$refs.input;
        },

        init() {
            // Inviando a metà caricamento resterebbe «Caricamento…» nel testo e l'immagine andrebbe persa.
            this.input.form?.addEventListener('submit', (event) => {
                if (this.uploading === 0) return;
                event.preventDefault();
                event.stopImmediatePropagation();
                this.uploadError = window.translate('Aspetta la fine del caricamento, poi invia di nuovo.');
            }, true);
        },

        onInput() {
            const before = this.input.value.slice(0, this.input.selectionStart);
            const match = before.match(MENTION);

            if (!match) {
                this.close();
                return;
            }

            this.query = match[2];
            this.start = this.input.selectionStart - match[2].length - 1;
            this.position();
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.fetch(), 120);
        },

        async fetch() {
            const id = ++this.request;
            const params = new URLSearchParams({ q: this.query });
            if (project) params.set('project', project);

            try {
                const response = await fetch(`${url}?${params}`, { headers: { Accept: 'application/json' } });
                if (!response.ok || id !== this.request) return;
                this.items = await response.json();
            } catch {
                this.items = [];
            }

            this.active = 0;
            this.open = this.items.length > 0;
        },

        onKeydown(event) {
            if (!this.open) {
                this.onShortcut(event);
                return;
            }

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const step = event.key === 'ArrowDown' ? 1 : -1;
                this.active = (this.active + step + this.items.length) % this.items.length;
            } else if (event.key === 'Enter' || event.key === 'Tab') {
                event.preventDefault();
                this.choose(this.items[this.active]);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                this.close();
            }
        },

        choose(item) {
            if (!item) return;

            const value = this.input.value;
            const end = this.input.selectionStart;
            const insert = `@${item.username} `;

            this.input.value = value.slice(0, this.start) + insert + value.slice(end);
            const caret = this.start + insert.length;
            this.input.setSelectionRange(caret, caret);
            this.input.focus();
            // Aggiorna wire:model / x-model.
            this.input.dispatchEvent(new Event('input', { bubbles: true }));
            this.close();
        },

        // Barra di formattazione: avvolge la selezione o inserisce un esempio.
        format(kind) {
            const el = this.input;
            const [start, end] = [el.selectionStart, el.selectionEnd];
            const selected = el.value.slice(start, end);
            const wraps = {
                bold: ['**', '**', 'grassetto'],
                italic: ['*', '*', 'corsivo'],
                strike: ['~~', '~~', 'barrato'],
                code: ['`', '`', 'codice'],
                link: ['[', '](https://)', window.translate('testo del link')],
            };
            const lines = { list: '- ', numbered: '1. ', quote: '> ', task: '- [ ] ' };
            let text;
            let caretStart;
            let caretEnd;

            if (wraps[kind]) {
                const [before, after, placeholder] = wraps[kind];
                const content = selected || placeholder;
                text = before + content + after;
                caretStart = start + before.length;
                caretEnd = caretStart + content.length;
            } else if (lines[kind]) {
                const lineStart = el.value.lastIndexOf('\n', start - 1) + 1;
                const block = el.value.slice(lineStart, end) || '';
                const prefixed = block.split('\n').map((line, i) => (kind === 'numbered' ? `${i + 1}. ` : lines[kind]) + line).join('\n');
                el.setSelectionRange(lineStart, end);
                text = prefixed;
                caretStart = lineStart + prefixed.length;
                caretEnd = caretStart;
            } else if (kind === 'codeblock') {
                const content = selected || 'codice';
                const nl = start > 0 && el.value[start - 1] !== '\n' ? '\n' : '';
                text = `${nl}\`\`\`\n${content}\n\`\`\`\n`;
                caretStart = start + nl.length + 4;
                caretEnd = caretStart + content.length;
            } else {
                return;
            }

            el.focus();
            // execCommand mantiene l'annulla (Ctrl+Z) del browser; ripiego se non disponibile.
            if (!document.execCommand('insertText', false, text)) {
                const s = el.selectionStart;
                el.value = el.value.slice(0, s) + text + el.value.slice(el.selectionEnd);
            }
            el.setSelectionRange(caretStart, caretEnd);
            el.dispatchEvent(new Event('input', { bubbles: true }));
        },

        onShortcut(event) {
            if (!(event.ctrlKey || event.metaKey)) return;
            const key = event.key.toLowerCase();
            if (key === 'b') { event.preventDefault(); this.format('bold'); }
            if (key === 'i') { event.preventDefault(); this.format('italic'); }
            if (key === 'k') { event.preventDefault(); this.format('link'); }
            if (key === 'enter') {
                event.preventDefault();
                this.input.closest('form')?.requestSubmit();
            }
        },

        async showPreview() {
            this.tab = 'preview';
            if (!previewUrl) return;
            this.previewLoading = true;
            try {
                const response = await fetch(previewUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ text: this.input.value }),
                });
                this.previewHtml = response.ok ? (await response.json()).html : '';
            } catch {
                this.previewHtml = '';
            }
            this.previewLoading = false;
        },

        // Immagini incollate o trascinate: caricate subito, nel testo va il riferimento Markdown.
        onPaste(event) {
            const files = [...(event.clipboardData?.files ?? [])];
            if (files.length && uploadUrl) {
                event.preventDefault();
                files.forEach((file) => this.upload(file));
            }
        },

        onDrop(event) {
            const files = [...(event.dataTransfer?.files ?? [])];
            if (files.length && uploadUrl) {
                event.preventDefault();
                files.forEach((file) => this.upload(file));
            }
        },

        async upload(file) {
            this.uploading++;
            this.uploadError = '';
            const placeholder = `![${window.translate('Caricamento…')} ${file.name || window.translate('immagine')}]()`;
            this.insertAtCaret(placeholder);

            const body = new FormData();
            body.append('file', file, file.name || 'immagine.png');

            try {
                const response = await fetch(uploadUrl, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body });
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || window.translate('Caricamento non riuscito'));
                this.replaceText(placeholder, data.markdown);
                if (attachmentsModel && this.$wire) {
                    const current = this.$wire.get(attachmentsModel) || [];
                    this.$wire.set(attachmentsModel, [...current, data.id], false);
                } else if (this.input.form) {
                    // Moduli normali: l'allegato si collega al salvataggio (campo attachments[]).
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = 'attachments[]';
                    hidden.value = data.id;
                    this.input.form.appendChild(hidden);
                }
            } catch (error) {
                this.replaceText(placeholder, '');
                this.uploadError = error.message;
            }
            this.uploading--;
            if (this.uploading === 0 && this.uploadError === window.translate('Aspetta la fine del caricamento, poi invia di nuovo.')) this.uploadError = '';
        },

        insertAtCaret(text) {
            const el = this.input;
            const pos = el.selectionStart;
            el.value = el.value.slice(0, pos) + text + el.value.slice(el.selectionEnd);
            el.setSelectionRange(pos + text.length, pos + text.length);
            el.dispatchEvent(new Event('input', { bubbles: true }));
        },

        replaceText(search, replacement) {
            const el = this.input;
            el.value = el.value.replace(search, () => replacement);
            el.dispatchEvent(new Event('input', { bubbles: true }));
        },

        close() {
            clearTimeout(this.timer);
            this.request++;
            this.open = false;
            this.items = [];
        },

        // Posizione del cursore nell'area di testo, con un elemento specchio.
        position() {
            const style = getComputedStyle(this.input);
            const mirror = document.createElement('div');

            for (const prop of ['boxSizing', 'width', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
                'borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth',
                'fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'tabSize']) {
                mirror.style[prop] = style[prop];
            }

            Object.assign(mirror.style, { position: 'absolute', visibility: 'hidden', whiteSpace: 'pre-wrap', overflowWrap: 'break-word', top: '0', left: '0' });
            mirror.textContent = this.input.value.slice(0, this.start);
            const marker = document.createElement('span');
            marker.textContent = '@';
            mirror.appendChild(marker);
            this.input.parentNode.appendChild(mirror);

            const lineHeight = parseFloat(style.lineHeight) || parseFloat(style.fontSize) * 1.5;
            this.top = marker.offsetTop - this.input.scrollTop + lineHeight + this.input.offsetTop;
            this.left = Math.min(marker.offsetLeft + this.input.offsetLeft, this.input.offsetLeft + this.input.clientWidth - 240);
            this.left = Math.max(this.input.offsetLeft, this.left);
            mirror.remove();
        },
    }));
});
