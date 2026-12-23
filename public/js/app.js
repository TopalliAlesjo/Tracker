/*
 * Scorciatoie da tastiera e comportamenti comuni.
 * Le scorciatoie non scattano mentre si scrive in un campo.
 */
(() => {
    const typing = (el) => el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));
    const click = (name) => document.querySelector(`[data-shortcut="${name}"]`)?.click();
    let pendingG = false;

    document.addEventListener('keydown', (event) => {
        if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.altKey || typing(event.target)) return;

        if (pendingG) {
            pendingG = false;
            if (event.key === 't') { event.preventDefault(); window.location.href = '/tickets'; }
            if (event.key === 'h') { event.preventDefault(); window.location.href = '/'; }
            return;
        }

        switch (event.key) {
            case '/':
                event.preventDefault();
                document.querySelector('[data-shortcut="search"]')?.focus();
                break;
            case 'c':
                if (document.querySelector('[data-shortcut="new"]')) { event.preventDefault(); click('new'); }
                break;
            case 'g':
                pendingG = true;
                setTimeout(() => { pendingG = false; }, 1200);
                break;
            case '?':
                event.preventDefault();
                window.dispatchEvent(new CustomEvent('open-shortcuts'));
                break;
            case 'n':
                if (document.querySelector('[data-shortcut="note"]')) {
                    event.preventDefault();
                    const note = document.querySelector('[data-shortcut="note"]');
                    note.scrollIntoView({ block: 'center' });
                    note.focus();
                }
                break;
            case 'w':
                if (document.querySelector('[data-shortcut="watch"]')) { event.preventDefault(); click('watch'); }
                break;
            case 'e':
                if (document.querySelector('[data-shortcut="edit"]')) { event.preventDefault(); click('edit'); }
                break;
            case '[':
                click('prev-page');
                break;
            case ']':
                click('next-page');
                break;
        }
    });

    document.addEventListener('alpine:init', () => {
        // Elenco ticket: j/k per spostarsi, o/Invio per aprire, x per selezionare.
        window.Alpine.data('ticketList', () => ({
            current: -1,
            rows() {
                return [...this.$root.querySelectorAll('[data-ticket-row]')];
            },
            onKey(event) {
                if (event.metaKey || event.ctrlKey || event.altKey || typing(event.target)) return;
                const rows = this.rows();
                if (!rows.length) return;

                if (event.key === 'j' || event.key === 'k') {
                    event.preventDefault();
                    this.current = Math.max(0, Math.min(rows.length - 1, this.current + (event.key === 'j' ? 1 : -1)));
                    rows.forEach((row, i) => row.classList.toggle('is-current', i === this.current));
                    rows[this.current].focus();
                    rows[this.current].scrollIntoView({ block: 'nearest' });
                } else if ((event.key === 'o' || event.key === 'Enter') && rows[this.current]) {
                    event.preventDefault();
                    window.location.href = rows[this.current].dataset.url;
                } else if (event.key === 'x' && rows[this.current]) {
                    event.preventDefault();
                    rows[this.current].querySelector('input[type="checkbox"]')?.click();
                }
            },
        }));
    });

    // «?»: finestra con l'elenco delle scorciatoie (layouts/app).
    window.addEventListener('open-shortcuts', () => {
        const dialog = document.getElementById('shortcuts-dialog');
        if (dialog && typeof dialog.showModal === 'function' && !dialog.open) dialog.showModal();
    });
})();
