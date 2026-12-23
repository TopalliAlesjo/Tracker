/* Presentation enhancements only. Original forms, permissions, values and handlers remain authoritative. */
(function ($) {
	'use strict';
	var root = document.documentElement;
	var translate = window.translate || function (text) { return text; };
	var labels = {
		light: translate('Attiva tema chiaro'), dark: translate('Attiva tema scuro'), system: translate('Usa tema di sistema'),
		search: translate('Cerca opzioni'), empty: translate('Nessun risultato'), navigation: translate('Navigazione principale'),
		collapse: translate('Riduci menu'), expand: translate('Espandi menu'), options: translate('Cerca opzioni'), any: translate('Qualsiasi')
	};
	var media = window.matchMedia('(prefers-color-scheme: dark)');
	var preference = null;
	var labelCounter = 0;
	try { preference = localStorage.getItem('tracker.theme'); } catch (error) { /* Private browsing. */ }
	if (preference !== 'light' && preference !== 'dark') { preference = null; }

	function applyTheme(value) {
		root.dataset.theme = value || (media.matches ? 'dark' : 'light');
		var dark = root.dataset.theme === 'dark';
		$('.theme-toggle').each(function () {
			var label = dark ? labels.light : labels.dark;
			this.setAttribute('aria-label', label);
			this.title = label;
			$(this).find('.sr-only').text(label);
			$(this).find('.fa').toggleClass('fa-sun-o', dark).toggleClass('fa-moon-o', !dark);
		});
	}

	var selectTargets = 'select';

	function enhanceSelects(scope) {
		enhanceFilterChoices(scope);
		if (!$.fn.select2) { return; }
		$(scope).find(selectTargets).add($(scope).filter(selectTargets)).each(function () {
			var select = $(this);
			if (this.dataset.uiCheckbox || select.hasClass('select2-hidden-accessible') || select.attr('data-ui-search') === 'false' || (!this.multiple && this.size > 1)) { return; }
			var modal = select.closest('.modal');
			var inline = select.parent().is('.form-inline, .form-inline > fieldset, .ui-control-row');
			var width = this.style.width || '100%';
			if (inline && !this.style.width) {
				var nativeWidth = window.getComputedStyle(this).width;
				width = parseFloat(nativeWidth) > 0 ? nativeWidth : 'resolve';
			}
			var options = {
				width: width, minimumResultsForSearch: this.options.length > 8 ? 0 : Infinity,
				dropdownAutoWidth: !inline,
				language: { noResults: function () { return labels.empty; } }
			};
			if (modal.length) { options.dropdownParent = modal; }
			select.select2(options);
			var labelledBy = select.data('select2').$selection.attr('aria-labelledby');
			var label = this.labels && this.labels.length ? this.labels[0].textContent.trim() : '';
			if (!label) {
				var cell = select.closest('td');
				var category = cell.prev('.category');
				var columnLabel = cell.closest('tr').prev('tr').children().eq(cell.index()).find('a').first();
				label = select.closest('.filter-field').find('legend').text().trim() || category.text().trim() || columnLabel.text().trim() || select.closest('form').find('input[type="submit"]').first().val();
			}
			if (label) {
				select.data('select2').$selection.attr('aria-label', label);
				// Keep Select2's selected-value reference, together with the visible field label.
				if (this.labels && this.labels.length) {
					var fieldLabel = this.labels[0];
					if (!fieldLabel.id) { fieldLabel.id = (this.id || 'ui-user-' + $('.select2').length) + '-label'; }
					select.data('select2').$selection.attr('aria-labelledby', fieldLabel.id + ' ' + labelledBy);
				} else {
					var labelId = 'ui-select-label-' + (++labelCounter);
					$('<span>', { id: labelId, 'class': 'sr-only', text: label }).prependTo(select.data('select2').$container);
					select.data('select2').$selection.attr('aria-labelledby', labelId + ' ' + labelledBy);
				}
			}
		});
	}

	// Native checkboxes edit the original multiple select; its name and submitted values stay intact.
	function enhanceFilterChoices(scope) {
		$(scope).find('.issue-filters select[multiple]').add($(scope).filter('.issue-filters select[multiple]')).each(function () {
			var select = this;
			if (select.dataset.uiCheckbox) { return; }
			if (!/\[\]$/.test(select.name)) { select.multiple = false; select.removeAttribute('size'); return; }
			select.dataset.uiCheckbox = 'true';
			var field = select.closest('.filter-field');
			var title = field.querySelector('legend').textContent.trim();
			var details = $('<details>', { 'class': 'filter-choice' }).insertAfter(select);
			var summary = $('<summary>', { 'aria-label': title }).appendTo(details);
			var value = $('<span>', { 'class': 'filter-choice-value' }).appendTo(summary);
			$('<i>', { 'class': 'fa fa-angle-down', 'aria-hidden': 'true' }).appendTo(summary);
			var panel = $('<div>', { 'class': 'filter-choice-panel' }).appendTo(details);
			var search = $('<input>', { type: 'search', placeholder: labels.options, 'aria-label': labels.options + ': ' + title });
			if (select.options.length > 8) { search.appendTo(panel); }
			var list = $('<div>', { 'class': 'filter-choice-list', role: 'group', 'aria-label': title }).appendTo(panel);
			var entries = [];
			Array.prototype.forEach.call(select.options, function (option) {
				var label = $('<label>', { 'class': 'filter-choice-option' }).appendTo(list);
				var checkbox = $('<input>', { type: 'checkbox', checked: option.selected, disabled: select.disabled || option.disabled || option.parentElement.disabled }).appendTo(label);
				$('<span>', { text: option.textContent.trim() }).appendTo(label);
				entries.push({ option: option, checkbox: checkbox[0], label: label[0] });
				checkbox.on('change', function () {
					option.selected = this.checked;
					if (this.checked) {
						entries.forEach(function (entry) {
							if (entry.option !== option && (option.value === '0' || entry.option.value === '0')) { entry.option.selected = false; }
						});
					}
					if (!select.selectedOptions.length) {
						var any = entries.find(function (entry) { return entry.option.value === '0'; });
						if (any) { any.option.selected = true; }
					}
					$(select).trigger('change');
				});
			});
			var empty = $('<p>', { text: labels.empty, 'class': 'filter-choice-empty', role: 'status', hidden: true }).appendTo(panel);
			search.on('input', function () {
				var term = this.value.toLocaleLowerCase();
				var count = 0;
				entries.forEach(function (entry) {
					entry.label.hidden = entry.option.textContent.toLocaleLowerCase().indexOf(term) === -1;
					if (!entry.label.hidden) { count++; }
				});
				empty.prop('hidden', count > 0);
			});
			function sync() {
				var selected = Array.prototype.map.call(select.selectedOptions, function (option) { return option.textContent.trim(); });
				value.text(selected.slice(0, 2).join(', ') + (selected.length > 2 ? ' +' + (selected.length - 2) : '') || labels.any);
				var description = title + ': ' + (selected.join(', ') || labels.any);
				summary.attr({ title: description, 'aria-label': description });
				entries.forEach(function (entry) { entry.checkbox.checked = entry.option.selected; });
			}
			$(select).on('change.modernUI', sync);
			details.on('toggle', function () {
				if (this.open) { $('.filter-choice').not(this).prop('open', false); }
			}).on('keydown', function (event) {
				if (event.key === 'Escape') { this.open = false; summary[0].focus(); event.stopPropagation(); }
			});
			select.hidden = true;
			sync();
		});
	}

	function enhanceActivities() {
		$('#bugnotes tr.bugnote').each(function () {
			var author = $(this).find('td.category > .pull-left').eq(1);
			var avatar = $(this).find('td.category > .pull-left').first();
			if (avatar.find('img, .activity-avatar').length) { return; }
			var name = (author.find('p').first().find('a').first().text() || author.find('p').first().text()).trim();
			var initials = name.split(/\s+/).slice(0, 2).map(function (part) { return Array.from(part)[0] || ''; }).join('').toLocaleUpperCase();
			$('<span>', { 'class': 'activity-avatar', 'aria-hidden': 'true', text: initials }).appendTo(avatar);
		});
	}

	$(function () {
		root.dataset.inputMethod = 'pointer';
		document.addEventListener('pointerdown', function () { root.dataset.inputMethod = 'pointer'; }, true);
		document.addEventListener('keydown', function (event) {
			if (['Tab', 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].indexOf(event.key) !== -1) {
				root.dataset.inputMethod = 'keyboard';
			}
		}, true);
		applyTheme(preference);
		$('#appearance-form input[name="palette"]').on('change', function () { root.dataset.palette = this.value; });
		$(document).on('click.modernUI', function (event) {
			$('.filter-choice[open], .language-menu[open]').each(function () { if (!this.contains(event.target)) { this.open = false; } });
		});
		$(document).on('keydown.modernUI', '.language-menu', function (event) {
			if (event.key === 'Escape') { this.open = false; this.querySelector('summary').focus(); }
		});
		// Existing login labels contain icons; give their inputs an explicit accessible name.
		$('#username, #password').each(function () {
			if (!this.hasAttribute('aria-label') && this.placeholder) { this.setAttribute('aria-label', this.placeholder); }
		});
		$(document).on('click.modernUI', '.theme-toggle', function () {
			preference = root.dataset.theme === 'dark' ? 'light' : 'dark';
			try { localStorage.setItem('tracker.theme', preference); } catch (error) { /* Still works in memory. */ }
			applyTheme(preference);
		});
		// Escape on the theme control restores OS preference, without adding another menu.
		$(document).on('keydown.modernUI', '.theme-toggle', function (event) {
			if (event.key === 'Escape') {
				preference = null;
				try { localStorage.removeItem('tracker.theme'); } catch (error) { /* Optional storage. */ }
				applyTheme(null);
			}
		});
		function systemChanged() { if (!preference) { applyTheme(null); } }
		if (media.addEventListener) { media.addEventListener('change', systemChanged); }
		else { media.addListener(systemChanged); }
		window.addEventListener('storage', function (event) {
			if (event.key === 'tracker.theme' || event.key === null) {
				preference = event.newValue === 'light' || event.newValue === 'dark' ? event.newValue : null;
				applyTheme(preference);
			}
		});

		$('#sidebar').attr('aria-label', labels.navigation);
		$('#sidebar .nav-list > li.active > a').attr('aria-current', 'page');
		var sidebar = $('#sidebar');
		$('#sidebar-btn').attr({ 'aria-label': sidebar.hasClass('menu-min') ? labels.expand : labels.collapse, 'aria-expanded': String(!sidebar.hasClass('menu-min')), 'aria-controls': 'sidebar' })
			.on('keydown.modernUI', function (event) {
				if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); this.click(); }
			});
		function updateSidebarControl() {
			var expanded = !sidebar.hasClass('menu-min');
			var label = expanded ? labels.collapse : labels.expand;
			$('#sidebar-btn').attr({ 'aria-expanded': String(expanded), 'aria-label': label, title: label }).find('.sidebar-toggle-label').text(label);
		}
		updateSidebarControl();
		$('#menu-toggler').attr({ 'aria-controls': 'sidebar', 'aria-expanded': String(sidebar.hasClass('display')) });
		if (sidebar.length) {
			new MutationObserver(function () {
				updateSidebarControl();
				$('#menu-toggler').attr('aria-expanded', String(sidebar.hasClass('display')));
			}).observe(sidebar[0], { attributes: true, attributeFilter: ['class'] });
		}

		enhanceSelects(document);
		enhanceActivities();
		$(document).on('select2:open.modernUI', function () {
			var search = document.querySelector('.select2-container--open .select2-search__field');
			if (search) { search.setAttribute('aria-label', labels.search); search.placeholder = labels.search; search.focus(); }
		});
		$(document).on('shown.bs.modal.modernUI', '.modal', function () { enhanceSelects(this); });
		// Filter AJAX inserts selects after page load. Observe additions, never replace original options.
		new MutationObserver(function (records) {
			records.forEach(function (record) {
				Array.prototype.forEach.call(record.addedNodes, function (node) {
					if (node.nodeType === 1 && !node.closest('.select2-container') && (node.matches(selectTargets) || node.querySelector(selectTargets))) { enhanceSelects(node); }
				});
			});
		}).observe(document.body, { childList: true, subtree: true });
	});
}(jQuery));
