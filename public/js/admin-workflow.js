/*
 * Editor degli stati (Gestisci → Stati e workflow, installazione):
 * apertura del dettaglio, mappa con frecce, evidenziazione delle tabelle.
 */
(() => {
    const register = (Alpine) => {
        Alpine.data('workflowEditor', () => ({
            init() {
                // Da un avviso, un errore o l'elenco: il dettaglio dev'essere visibile.
                this.off = this.$wire.on('wf-open', () => setTimeout(() => this.reveal(), 30));
            },
            destroy() { this.off?.(); },
            reveal() {
                const detail = document.getElementById('wf-detail');
                if (!detail) return;
                const top = detail.getBoundingClientRect().top;
                if (top < 70 || top > window.innerHeight * 0.6) detail.scrollIntoView({ block: 'start' });
                const invalid = detail.querySelector('[aria-invalid="true"]');
                const name = document.getElementById('wf-name');
                if (invalid) invalid.focus({ preventScroll: true });
                else if (name && name.value === '') name.focus({ preventScroll: true });
            },
        }));

        Alpine.data('workflowMap', (nodes, first) => ({
            nodes,
            current: first,
            paths: { prev: '', next: '' },
            get node() { return this.nodes[this.current]; },
            init() {
                this.observer = new ResizeObserver(() => this.draw());
                this.observer.observe(this.$refs.focus);
                this.$nextTick(() => this.draw());
            },
            destroy() { this.observer?.disconnect(); },
            choose(uid) {
                this.current = uid;
                // Ricordato nell'indirizzo e nelle altre viste, senza chiamare il server.
                this.$wire.selected = uid;
                this.$nextTick(() => this.draw());
            },
            relation(uid) {
                if (uid === this.current) return 'self';
                const next = this.node.next.includes(uid);
                const prev = this.node.prev.includes(uid);
                return next && prev ? 'both' : next ? 'next' : prev ? 'prev' : 'none';
            },
            nodeClass(uid) { return `is-${this.relation(uid)}`; },
            relationLabel(uid) {
                const text = { self: 'scelto', next: '→ si può andare', prev: '← si arriva', both: '⇄ andata e ritorno' }[this.relation(uid)];
                return text ? window.translate(text) : '';
            },
            draw() {
                const box = this.$refs.focus;
                const center = this.$refs.center;
                if (!box || !center) return;
                const origin = box.getBoundingClientRect();
                const c = center.getBoundingClientRect();
                const y = c.top + c.height / 2 - origin.top;
                const curve = (x1, y1, x2, y2) => {
                    const bend = (x2 - x1) / 2;
                    return `M${x1} ${y1}C${x1 + bend} ${y1} ${x2 - bend} ${y2} ${x2} ${y2}`;
                };
                const head = (x, at) => `M${x - 7} ${at - 5}L${x} ${at}L${x - 7} ${at + 5}`;
                const out = { prev: '', next: '' };
                box.querySelectorAll('[data-side]').forEach((card) => {
                    const r = card.getBoundingClientRect();
                    const mid = r.top + r.height / 2 - origin.top;
                    if (card.dataset.side === 'prev') {
                        out.prev += curve(r.right - origin.left + 4, mid, c.left - origin.left - 6, y);
                    } else {
                        const x = r.left - origin.left - 6;
                        out.next += curve(c.right - origin.left + 4, y, x, mid) + head(x, mid);
                    }
                });
                if (out.prev) out.prev += head(c.left - origin.left - 6, y);
                this.paths = out;
            },
        }));

        Alpine.data('workflowMatrix', () => ({
            mark(target) {
                const cell = target?.closest?.('td, th');
                const column = cell && cell.cellIndex > 0 ? cell.cellIndex : -1;
                if (column === this.column) return;
                this.column = column;
                this.$root.querySelectorAll('.is-col').forEach((el) => el.classList.remove('is-col'));
                if (column > 0) this.$root.querySelectorAll(`tr > :nth-child(${column + 1})`).forEach((el) => el.classList.add('is-col'));
            },
            column: -1,
        }));
    };

    if (window.Alpine?.version) register(window.Alpine);
    else document.addEventListener('alpine:init', () => register(window.Alpine));
})();
