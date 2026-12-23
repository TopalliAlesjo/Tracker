/*
 * Comportamenti propri di Tracker, accanto a common.js e modern-ui.js del vecchio tracker.
 */
(function ($) {
	'use strict';

	// «?» apre l'elenco delle scorciatoie (app.js invia l'evento).
	window.addEventListener('open-shortcuts', function () {
		var dialog = document.querySelector('.shortcuts-dialog');
		if (dialog && dialog.showModal) { dialog.showModal(); }
	});

	// Select2 cambia il valore con un evento jQuery che Livewire non vede:
	// lo ripete come evento nativo sulle tendine dentro un componente Livewire.
	$(document).on('change', '[wire\\:id] select', function (event) {
		if (event.originalEvent || this.dataset.trackerBridging) { return; }
		this.dataset.trackerBridging = '1';
		this.dispatchEvent(new Event('change', { bubbles: true }));
		delete this.dataset.trackerBridging;
	});

	// Conferma per i pulsanti che eliminano (data-confirm="testo").
	$(document).on('submit', 'form[data-confirm]', function (event) {
		if (!window.confirm(this.dataset.confirm)) { event.preventDefault(); }
	});
}(jQuery));

// Nuova segnalazione: anomalie simili mentre si scrive il riassunto.
(() => {
	const box = document.getElementById('similar-tickets');
	const input = document.getElementById('summary');
	if (!box || !input) return;
	const list = box.querySelector('ul');
	let timer = null;
	let last = '';

	const search = async () => {
		const q = input.value.trim();
		if (q === last) return;
		last = q;
		if (q.length < 4) { box.hidden = true; return; }
		try {
			const url = `${box.dataset.url}?project_id=${encodeURIComponent(box.dataset.project)}&q=${encodeURIComponent(q)}`;
			const response = await fetch(url, { headers: { Accept: 'application/json' } });
			const items = response.ok ? await response.json() : [];
			list.replaceChildren(...items.map((item) => {
				const li = document.createElement('li');
				const a = document.createElement('a');
				a.href = item.url;
				a.target = '_blank';
				a.rel = 'noopener';
				a.textContent = `${item.id}: ${item.summary}`;
				const status = document.createElement('span');
				status.className = 'small';
				status.textContent = ` (${item.status})`;
				li.append(a, status);
				return li;
			}));
			box.hidden = items.length === 0;
		} catch {
			box.hidden = true;
		}
	};

	input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 400); });
})();

// Testo predefinito: si inserisce nella nota dove si trova il cursore.
document.addEventListener('change', (event) => {
	const select = event.target.closest?.('select[data-note-template]');
	if (!select || select.value === '') return;
	const area = document.getElementById(select.dataset.noteTemplate);
	if (area) {
		const start = area.selectionStart ?? area.value.length;
		const end = area.selectionEnd ?? area.value.length;
		const before = area.value.slice(0, start);
		const glue = before !== '' && !before.endsWith('\n') ? '\n' : '';
		area.value = before + glue + select.value + area.value.slice(end);
		area.dispatchEvent(new Event('input', { bubbles: true }));
		area.focus();
	}
	select.value = '';
});

// Bozze il cui testo è stato salvato: lo dice il server nella pagina successiva all'invio.
(() => {
	const saved = document.querySelector('[data-clear-drafts]');
	if (!saved) return;
	try { JSON.parse(saved.dataset.clearDrafts).forEach((key) => window.localStorage.removeItem(key)); } catch { /* memoria del browser non disponibile */ }
})();

// Bozza della segnalazione salvata nel browser: non si perde se la sessione
// scade, l'invio non riesce o la pagina si chiude.
(() => {
	const form = document.querySelector('form[data-report-draft]');
	if (!form) return;
	const key = form.dataset.reportDraft;
	const names = ['summary', 'description', 'steps_to_reproduce', 'additional_info'];
	const fields = names.map((name) => form.querySelector(`[name="${name}"]`)).filter(Boolean);
	const storage = (() => { try { return window.localStorage; } catch { return null; } })();
	if (!storage || fields.length === 0) return;

	const read = () => { try { return JSON.parse(storage.getItem(key) || 'null'); } catch { return null; } };
	const draft = read();
	const empty = fields.every((f) => f.value.trim() === '');
	// Bozze più vecchie di una settimana si ignorano.
	if (draft && empty && Date.now() - (draft.at || 0) < 7 * 24 * 3600 * 1000) {
		fields.forEach((f) => {
			if (typeof draft.values?.[f.name] === 'string') {
				f.value = draft.values[f.name];
				f.dispatchEvent(new Event('input', { bubbles: true }));
			}
		});
		const banner = document.createElement('div');
		banner.className = 'alert alert-info report-draft-banner';
		banner.textContent = `${window.translate('Ripristinata la bozza non inviata.')} `;
		const discard = document.createElement('button');
		discard.type = 'button';
		discard.className = 'btn btn-xs btn-white btn-round';
		discard.textContent = window.translate('Scarta la bozza');
		discard.addEventListener('click', () => {
			storage.removeItem(key);
			fields.forEach((f) => { f.value = ''; f.dispatchEvent(new Event('input', { bubbles: true })); });
			banner.remove();
		});
		banner.append(discard);
		form.prepend(banner);
	}

	let timer = null;
	const save = () => {
		const values = Object.fromEntries(fields.map((f) => [f.name, f.value]));
		if (Object.values(values).every((v) => v.trim() === '')) { storage.removeItem(key); return; }
		try { storage.setItem(key, JSON.stringify({ at: Date.now(), values })); } catch { /* spazio esaurito */ }
	};
	form.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(save, 800); });
	form.addEventListener('submit', () => { clearTimeout(timer); save(); });
})();

// Anteprima degli allegati nel popup: immagini, PDF, video e codice (come testo).
(() => {
	const dialog = document.getElementById('attachment-dialog');
	if (!dialog || !dialog.showModal) return;
	const body = dialog.querySelector('[data-attachment-body]');
	const title = dialog.querySelector('.attachment-dialog-title');
	const download = dialog.querySelector('[data-attachment-download]');
	const message = (text) => { const p = document.createElement('p'); p.className = 'attachment-dialog-message'; p.textContent = text; return p; };

	const open = async (button) => {
		const { attachmentPreview: kind, url, title: name } = button.dataset;
		title.textContent = name;
		download.href = button.dataset.download;
		dialog.dataset.kind = kind;
		body.replaceChildren();
		if (kind === 'image') {
			const img = document.createElement('img');
			img.src = url;
			img.alt = name;
			body.append(img);
		} else if (kind === 'pdf') {
			const frame = document.createElement('iframe');
			frame.src = url;
			frame.title = name;
			body.append(frame);
		} else if (kind === 'video') {
			const video = document.createElement('video');
			video.src = url;
			video.controls = true;
			video.preload = 'metadata';
			body.append(video);
		} else if (kind === 'code') {
			body.append(message(window.translate('Caricamento…')));
		}
		dialog.showModal();

		if (kind !== 'code') return;
		try {
			const response = await fetch(url, { headers: { Accept: 'application/json' } });
			if (!response.ok) throw new Error(String(response.status));
			const data = await response.json();
			const pre = document.createElement('pre');
			const code = document.createElement('code');
			pre.className = `line-numbers language-${data.language}`;
			code.className = `language-${data.language}`;
			code.textContent = data.content;
			pre.append(code);
			body.replaceChildren(pre);
			if (window.Prism && data.language !== 'none') window.Prism.highlightElement(code);
		} catch {
			body.replaceChildren(message(window.translate('Impossibile leggere il file. Puoi scaricarlo.')));
		}
	};

	document.addEventListener('click', (event) => {
		const button = event.target.closest('[data-attachment-preview]');
		if (button) { event.preventDefault(); open(button); }
	});
	dialog.querySelector('[data-attachment-close]').addEventListener('click', () => dialog.close());
	// Clic fuori dal riquadro: chiude.
	dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
	// Chiudendo si ferma il video e si libera la memoria.
	dialog.addEventListener('close', () => body.replaceChildren());
})();

// Versioni di una nota nel popup (senza JavaScript il link apre la pagina).
(() => {
	const dialog = document.getElementById('attachment-dialog');
	if (!dialog || !dialog.showModal) return;
	const body = dialog.querySelector('[data-attachment-body]');
	const title = dialog.querySelector('.attachment-dialog-title');
	document.addEventListener('click', async (event) => {
		const link = event.target.closest('[data-note-revisions]');
		if (!link || event.ctrlKey || event.metaKey || event.shiftKey) return;
		event.preventDefault();
		title.textContent = link.dataset.title;
		dialog.dataset.kind = 'revisions';
		const loading = document.createElement('p');
		loading.className = 'attachment-dialog-message';
		loading.textContent = window.translate('Caricamento…');
		body.replaceChildren(loading);
		dialog.showModal();
		try {
			const response = await fetch(link.href, { headers: { 'X-Fragment': '1', Accept: 'text/html' } });
			if (!response.ok) throw new Error(String(response.status));
			// HTML generato da Tracker (testi già filtrati dal formattatore).
			const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
			body.replaceChildren(...doc.body.childNodes);
			if (window.Prism) body.querySelectorAll('pre code[class*="language-"]').forEach((el) => window.Prism.highlightElement(el));
		} catch {
			loading.textContent = window.translate('Impossibile caricare le versioni.');
			body.replaceChildren(loading);
		}
	});
})();

// «Copia» accanto ai blocchi di configurazione (data-copy="#id").
document.addEventListener('click', async (event) => {
	const button = event.target.closest('[data-copy]');
	if (!button || button.dataset.copied) return;
	const source = document.querySelector(button.dataset.copy);
	if (!source) return;
	try {
		await navigator.clipboard.writeText(source.textContent.trim());
		const label = button.innerHTML;
		button.dataset.copied = '1';
		button.textContent = window.translate('✓ Copiato');
		setTimeout(() => { button.innerHTML = label; delete button.dataset.copied; }, 1500);
	} catch {
		window.getSelection()?.selectAllChildren(source);
	}
});

// «Torna su»: compare solo dopo aver scorso, così non copre i riquadri in cima alla pagina.
(function () {
    const update = () => {
        const button = document.getElementById('btn-scroll-up');
        if (button) button.classList.toggle('is-idle', window.scrollY < 400);
    };
    window.addEventListener('scroll', update, { passive: true });
    document.addEventListener('DOMContentLoaded', update);
    update();
})();
