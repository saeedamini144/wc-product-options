(function () {
	'use strict';
	var stickyWidgets = [], stickySpacer;
	// Translated strings come from wp_localize_script (wcpoI18n); English is the fallback.
	var i18nDefaults = { showLess: 'Show less', showMore: 'Show more', optionsFound: '%s options found', noOptions: 'No options found', outOfStock: 'Out of stock', incompatible: 'Not available with the current selection', separator: '; ', checking: 'Checking option availability…', checkFailed: 'Availability check failed. Select an option again.', adding: 'Adding…', selectAttributesQty: 'Select attributes and quantity', viewProduct: 'View product', selectAttributes: 'Select the attributes', selectedProduct: 'Selected product', quantity: '%s pcs', calculating: 'Calculating…', calcFailed: 'Calculation failed', genericError: 'An error occurred. Please try again.', noResponse: 'No purchase response was received. Try again to check the same request.' };
	function t(key) { var strings = window.wcpoI18n || {}; return strings[key] || i18nDefaults[key]; }
	function change(element) {
		if (window.jQuery) { window.jQuery(element).trigger('change'); }
		else { element.dispatchEvent(new Event('change', { bubbles: true })); }
	}
	// Persian and Arabic digits match their Latin equivalents in option search.
	function searchText(text) {
		return String(text || '').trim().toLocaleLowerCase().replace(/[۰-۹٠-٩]/g, function (digit) { return String(digit.charCodeAt(0) & 15); });
	}
	function updateSticky() {
		if (!window.matchMedia) { return; }
		var mobile = window.matchMedia('(max-width: 767px)').matches, active = null;
		stickyWidgets = stickyWidgets.filter(function (item) { return item.root.isConnected !== false; });
		stickyWidgets.forEach(function (item) {
			item.bar.hidden = true;
			var rect = item.actions.getBoundingClientRect();
			if (mobile && rect.width > 0 && rect.bottom < 0 && (!active || rect.bottom > active.actions.getBoundingClientRect().bottom)) { active = item; }
		});
		if (active) { active.bar.hidden = false; }
		if (!stickySpacer && active) {
			stickySpacer = document.createElement('div');
			stickySpacer.className = 'wcpo-sticky-space';
			stickySpacer.setAttribute('aria-hidden', 'true');
			document.body.appendChild(stickySpacer);
		}
		if (stickySpacer) {
			var barRect = active ? active.bar.getBoundingClientRect() : null;
			stickySpacer.style.height = active ? (barRect.height + Math.max(0, window.innerHeight - barRect.bottom) + 16) + 'px' : '0px';
		}
	}
	if (window.addEventListener) {
		var stickyFrame = false;
		window.addEventListener('scroll', function () {
			if (!stickyFrame && window.requestAnimationFrame) { stickyFrame = true; window.requestAnimationFrame(function () { stickyFrame = false; updateSticky(); }); }
		}, { passive: true });
		window.addEventListener('resize', updateSticky);
	}
	function initWidget(root, initializeVariation) {
		if (!root || root.dataset.wcpoInit === '1') { return; }
		var form = root.querySelector('.wcpo-form');
		if (!form) { return; }
		root.dataset.wcpoInit = '1';
		var $form = window.jQuery ? window.jQuery(form) : null;
		var isVariable = form.classList.contains('variations_form'), purchasable = !isVariable, pending = false;
		var selects = Array.prototype.slice.call(form.querySelectorAll('.wcpo-attribute-select'));
		var baseOptions = selects.map(function (select) { return Array.prototype.map.call(select.options, function (o) { return { value: o.value, text: o.textContent || o.text || o.value }; }); });
		var availability = null, matching = null, request = null, requestVersion = 0, availabilityTimer = null, availabilityKey = null;
		var availabilityCache = new Map(), quoteCache = new Map(), quoteTimer = null, quoteRequest = null, quoteVersion = 0;
		var status = form.querySelector('.wcpo-option-status'), feedback = form.querySelector('.wcpo-feedback');
		var variationData = $form ? $form.data('product_variations') : null;
		var qtyInput = root.querySelector('.wcpo-qty-input, .wcpo-hidden-quantity input.qty');
		var summary = root.querySelector('.wcpo-summary'), sticky = root.querySelector('.wcpo-sticky');
		var unit = root.querySelector('.wcpo-summary-unit'), total = root.querySelector('.wcpo-summary-total'), selection = root.querySelector('.wcpo-summary-selection');
		var retryQuote = root.querySelector('.wcpo-quote-retry');
		var lastSubmitter = null, purchaseIdentity = null;
		var groups = Array.prototype.map.call(root.querySelectorAll('.wcpo-attribute'), function (group) {
			var name = group.getAttribute('data-attribute-name');
			return { element: group, name: name, select: selects.filter(function (select) { return select.name === name; })[0], buttons: Array.prototype.slice.call(group.querySelectorAll('.wcpo-option')) };
		});
		function chosenAttributes() {
			var chosen = {};
			selects.forEach(function (select) { chosen[select.name] = select.value; });
			return chosen;
		}
		function inlineAvailability() {
			if (!Array.isArray(variationData)) { return; }
			var chosen = chosenAttributes();
			availability = {}; matching = {};
			selects.forEach(function (select, index) {
				availability[select.name] = []; matching[select.name] = [];
				baseOptions[index].forEach(function (option) {
					if (option.value === '') { return; }
					variationData.forEach(function (variation) {
						if (!variation.variation_is_active || !variation.variation_is_visible || !variation.is_purchasable) { return; }
						var fits = selects.every(function (other) {
							var value = other === select ? option.value : chosen[other.name], actual = variation.attributes[other.name];
							return !value || !actual || actual === value;
						});
						if (fits && matching[select.name].indexOf(option.value) === -1) { matching[select.name].push(option.value); }
						if (fits && variation.is_in_stock && availability[select.name].indexOf(option.value) === -1) { availability[select.name].push(option.value); }
					});
				});
			});
		}
		function filterGroup(group) {
			if (!group.element.querySelector) { return; }
			var search = group.element.querySelector('.wcpo-option-search'), more = group.element.querySelector('.wcpo-options-more');
			if (!more) { return; }
			var query = search ? searchText(search.value) : '', count = 0;
			var expanded = more.getAttribute('aria-expanded') === 'true', limit = parseInt(group.element.getAttribute('data-wcpo-limit'), 10) || 8;
			group.buttons.forEach(function (button) {
				var matches = searchText(button.getAttribute('data-label') || button.getAttribute('aria-label')).indexOf(query) !== -1;
				if (matches) { count++; }
				button.hidden = !matches || (!query && !expanded && count > limit && !button.classList.contains('is-active'));
			});
			more.hidden = !!query;
			more.textContent = expanded ? t('showLess') : t('showMore');
			var result = group.element.querySelector('.wcpo-filter-status');
			if (result) { result.textContent = query ? (count ? t('optionsFound').replace('%s', count) : t('noOptions')) : ''; }
		}
		function syncButtons() {
			inlineAvailability();
			groups.forEach(function (group) {
				group.buttons.forEach(function (button) {
					var value = button.getAttribute('data-value'), active = !!group.select && group.select.value === value;
					var option = group.select && Array.prototype.filter.call(group.select.options, function (item) { return item.value === value; })[0];
					var known = availability && availability[group.name];
					var allowed = known ? known.indexOf(value) !== -1 : !!option && !option.disabled;
					var reason = !allowed ? (matching && matching[group.name] && matching[group.name].indexOf(value) !== -1 ? t('outOfStock') : t('incompatible')) : '';
					button.disabled = !allowed;
					button.classList.toggle('is-active', active); button.classList.toggle('is-disabled', !allowed);
					button.setAttribute('aria-pressed', active ? 'true' : 'false'); button.setAttribute('aria-disabled', allowed ? 'false' : 'true');
					var label = button.getAttribute('data-label') || value;
					button.setAttribute('aria-label', label + (reason ? t('separator') + reason : '')); button.setAttribute('title', reason || label);
					var badge = button.querySelector ? button.querySelector('.wcpo-option-reason') : null;
					if (badge) { badge.textContent = reason; }
				});
				filterGroup(group);
			});
		}
		function clearAvailability() { availabilityCache.clear(); availabilityKey = null; }
		function refreshAvailability(force) {
			var url = form.getAttribute('data-wcpo-availability-url');
			syncButtons();
			if (!url || !$form || !groups.length) { return; }
			var attributes = chosenAttributes(), key = JSON.stringify(attributes), cached = availabilityCache.get(key);
			if (!force && key === availabilityKey && (request || availabilityTimer)) { return; }
			availabilityKey = key;
			var version = ++requestVersion;
			if (availabilityTimer) { window.clearTimeout(availabilityTimer); availabilityTimer = null; }
			if (request) { request.abort(); request = null; }
			// Cached selections must invalidate older requests and delayed sends too.
			if (!force && cached && Date.now() - cached.time < 5000) { availability = cached.available; matching = cached.matching; syncButtons(); if (status) { status.textContent = ''; } return; }
			if (status) { status.textContent = t('checking'); }
			function send() {
				availabilityTimer = null;
				request = window.jQuery.ajax({ url: url, method: 'POST', dataType: 'json', timeout: 15000, data: { product_id: root.getAttribute('data-product-id'), attributes: attributes } }).done(function (response) {
					if (version !== requestVersion) { return; }
					request = null;
					if (response && response.success && response.data) {
						availability = response.data.available || response.data; matching = response.data.matching || null;
						availabilityCache.set(key, { time: Date.now(), available: availability, matching: matching });
						if (availabilityCache.size > 30) { availabilityCache.delete(availabilityCache.keys().next().value); }
						syncButtons(); if (status) { status.textContent = ''; }
					} else if (status) { status.textContent = t('checkFailed'); }
				}).fail(function (xhr, reason) {
					if (version !== requestVersion) { return; }
					request = null; availabilityKey = null;
					if (reason !== 'abort' && status) { status.textContent = t('checkFailed'); }
				});
			}
			if (window.setTimeout) { availabilityTimer = window.setTimeout(send, 180); } else { send(); }
		}
		groups.forEach(function (group) {
			group.buttons.forEach(function (button) {
				button.addEventListener('click', function () {
					if (button.disabled || !group.select) { return; }
					group.select.value = button.classList.contains('is-active') ? '' : button.getAttribute('data-value'); change(group.select);
				});
			});
			if (group.element.querySelector) {
				var search = group.element.querySelector('.wcpo-option-search'), more = group.element.querySelector('.wcpo-options-more');
				if (search) { search.addEventListener('input', function () { filterGroup(group); }); }
				if (more) { more.addEventListener('click', function () { more.setAttribute('aria-expanded', more.getAttribute('aria-expanded') === 'true' ? 'false' : 'true'); filterGroup(group); }); }
			}
		});
		function normalizeQuantity(value) {
			var min = parseInt(qtyInput.getAttribute('min'), 10) || 1, max = parseInt(qtyInput.getAttribute('max'), 10) || 0, step = parseInt(qtyInput.getAttribute('step'), 10) || 1;
			var number = parseInt(value, 10); number = isNaN(number) ? min : Math.max(min, number);
			if (max >= min) { number = Math.min(max, number); }
			return min + Math.floor((number - min) / step) * step;
		}
		function validQuantity() {
			if (!qtyInput) { return true; }
			var value = Number(qtyInput.value), min = parseInt(qtyInput.getAttribute('min'), 10) || 1, max = parseInt(qtyInput.getAttribute('max'), 10) || 0, step = parseInt(qtyInput.getAttribute('step'), 10) || 1;
			return Number.isInteger(value) && value >= min && (!max || value <= max) && (value - min) % step === 0;
		}
		function setQuantity(value) { qtyInput.value = normalizeQuantity(value); change(qtyInput); }
		function setPurchasable(allowed) {
			purchasable = allowed;
			form.querySelectorAll('button[type="submit"]').forEach(function (button) { button.disabled = !allowed || pending || !validQuantity(); });
			updateStickyText();
		}
		function updateStickyText() {
			if (!sticky) { return; }
			var button = sticky.querySelector('.wcpo-sticky-submit');
			var original = form.querySelector('.wcpo-cart-btn') || form.querySelector('.wcpo-quick-buy');
			button.disabled = pending;
			button.textContent = pending ? t('adding') : (!purchasable || !validQuantity() ? t('selectAttributesQty') : original ? original.textContent : t('viewProduct'));
		}
		function formData(submitter) {
			var data = $form.serializeArray().filter(function (field) { return field.name !== 'add-to-cart' && field.name !== 'product_id' && field.name !== 'wcpo_quick_buy'; });
			data.push({ name: 'product_id', value: root.getAttribute('data-product-id') });
			if (submitter && submitter.name === 'wcpo_quick_buy') { data.push({ name: submitter.name, value: submitter.value }); }
			return data;
		}
		function paintQuote(data) {
			if (unit) { unit.innerHTML = data.unit_html; } if (total) { total.innerHTML = data.total_html; }
			if (sticky) { sticky.querySelector('.wcpo-sticky-total').innerHTML = data.total_html; }
			if (retryQuote) { retryQuote.hidden = true; }
			if (summary) { summary.setAttribute('aria-busy', 'false'); }
			updateSticky();
		}
		function refreshSummary(force) {
			var pieces = [];
			selects.forEach(function (select, index) {
				var option = baseOptions[index].filter(function (item) { return item.value === select.value; })[0];
				if (select.value && option) { pieces.push((select.getAttribute('data-label') || '') + ': ' + option.text); }
			});
			var text = pieces.length ? pieces.join(' / ') : (isVariable ? t('selectAttributes') : t('selectedProduct'));
			text += ' / ' + t('quantity').replace('%s', qtyInput ? qtyInput.value : '1');
			if (selection) { selection.textContent = text; }
			if (sticky) { sticky.querySelector('.wcpo-sticky-selection').textContent = text; }
			updateStickyText();
			updateSticky();
			var url = form.getAttribute('data-wcpo-quote-url');
			if ((!summary && !sticky) || !url || !$form) { return; }
			var version = ++quoteVersion;
			if (quoteTimer) { window.clearTimeout(quoteTimer); quoteTimer = null; }
			if (quoteRequest) { quoteRequest.abort(); quoteRequest = null; }
			if (!purchasable || !validQuantity()) { paintQuote({ unit_html: '—', total_html: '—' }); return; }
			var data = formData(null), key = JSON.stringify(data), cached = quoteCache.get(key);
			if (!force && cached && Date.now() - cached.time < 5000) { paintQuote(cached.data); return; }
			if (total) { total.textContent = t('calculating'); } if (summary) { summary.setAttribute('aria-busy', 'true'); }
			function failed() {
				if (version !== quoteVersion) { return; }
				if (total) { total.textContent = t('calcFailed'); } if (retryQuote) { retryQuote.hidden = false; }
				if (summary) { summary.setAttribute('aria-busy', 'false'); }
			}
			function send() {
				quoteTimer = null;
				quoteRequest = window.jQuery.ajax({ url: url, method: 'POST', dataType: 'json', data: data, timeout: 15000 }).done(function (response) {
					if (version !== quoteVersion) { return; }
					quoteRequest = null;
					if (response && response.success) { quoteCache.set(key, { time: Date.now(), data: response.data }); if (quoteCache.size > 30) { quoteCache.delete(quoteCache.keys().next().value); } paintQuote(response.data); }
					else { failed(); }
				}).fail(function (xhr, reason) { if (reason !== 'abort') { failed(); } });
			}
			if (window.setTimeout) { quoteTimer = window.setTimeout(send, 180); } else { send(); }
		}
		if (retryQuote) { retryQuote.addEventListener('click', function () { refreshSummary(true); }); }
		if (qtyInput) {
			root.querySelectorAll('.wcpo-qty-plus, .wcpo-qty-minus').forEach(function (button) {
				button.addEventListener('click', function () { var step = parseInt(qtyInput.getAttribute('step'), 10) || 1; setQuantity(normalizeQuantity(qtyInput.value) + (button.classList.contains('wcpo-qty-plus') ? step : -step)); });
			});
			qtyInput.addEventListener('blur', function () { setQuantity(qtyInput.value); });
			if ($form) { window.jQuery(qtyInput).on('change.wcpo input.wcpo', function () { setPurchasable(purchasable); refreshSummary(false); }); }
			else { qtyInput.addEventListener('change', function () { refreshSummary(false); }); }
		}
		function showFeedback(data, error) {
			if (!feedback) { return; }
			feedback.classList.toggle('is-error', error);
			if (data.notices) { feedback.innerHTML = data.notices; } else { feedback.textContent = data.message || t('genericError'); }
		}
		form.querySelectorAll('button[type="submit"]').forEach(function (button) { button.addEventListener('click', function () { lastSubmitter = button; }); });
		if (isVariable) { setPurchasable(false); } else { setPurchasable(true); }
		form.addEventListener('submit', function (event) {
			var variationId = form.querySelector('input.variation_id');
			if (!purchasable || pending || !validQuantity() || (isVariable && (!variationId || !(parseInt(variationId.value, 10) > 0)))) { event.preventDefault(); return; }
			if (qtyInput) { setQuantity(qtyInput.value); }
			var url = form.getAttribute('data-wcpo-buy-url');
			if (!url || !$form) { return; }
			event.preventDefault();
			var submitter = event.submitter || lastSubmitter || form.querySelector('button[type="submit"]');
			var data = formData(submitter), fingerprint = JSON.stringify(data), targetTab = null;
			if (!purchaseIdentity || purchaseIdentity.fingerprint !== fingerprint) {
				purchaseIdentity = { fingerprint: fingerprint, id: window.crypto && window.crypto.randomUUID ? window.crypto.randomUUID() : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2) + '-' + Math.random().toString(36).slice(2) };
			}
			data.push({ name: 'wcpo_request_id', value: purchaseIdentity.id });
			if (submitter && submitter.getAttribute('formtarget') === '_blank') { targetTab = window.open('about:blank', '_blank'); if (targetTab) { targetTab.opener = null; } }
			pending = true; form.setAttribute('aria-busy', 'true'); root.classList.toggle('is-purchasing', true); setPurchasable(purchasable);
			var label = submitter && submitter.querySelector('.wcpo-cart-text, .wcpo-quick-text'), oldLabel = label ? label.textContent : '';
			if (label) { label.textContent = t('adding'); }
			if (feedback) { feedback.textContent = ''; }
			function failed(xhr) {
				if (targetTab) { targetTab.close(); }
				var error = xhr && xhr.responseJSON && xhr.responseJSON.data;
				showFeedback(error || { message: t('noResponse') }, true);
				clearAvailability(); refreshAvailability(true);
			}
			window.jQuery.ajax({ url: url, method: 'POST', dataType: 'json', data: data, timeout: 30000 }).done(function (response) {
				if (!response || !response.success) { failed({ responseJSON: response }); return; }
				purchaseIdentity = null; quoteCache.clear(); clearAvailability();
				showFeedback(response.data, false);
				window.jQuery(document.body).trigger('added_to_cart', [response.data.fragments, response.data.cart_hash, window.jQuery(submitter)]);
				if (response.data.redirect) { if (targetTab) { targetTab.location.href = response.data.redirect; } else { window.location.assign(response.data.redirect); } }
				else if (targetTab) { targetTab.close(); }
				refreshAvailability(true); refreshSummary(true);
			}).fail(failed).always(function () {
				pending = false; form.setAttribute('aria-busy', 'false'); root.classList.toggle('is-purchasing', false);
				if (label) { label.textContent = oldLabel; } setPurchasable(purchasable);
			});
		});
		if ($form && isVariable) {
			$form.on('wc_variation_form.wcpo', function () { root.dataset.wcpoVariationReady = '1'; });
			$form.on('change.wcpo', '.wcpo-attribute-select', function () { setPurchasable(false); availability = null; matching = null; refreshAvailability(false); refreshSummary(false); });
			$form.on('woocommerce_update_variation_values.wcpo reset_data.wcpo', syncButtons);
			$form.on('hide_variation.wcpo reset_data.wcpo', function () { setPurchasable(false); refreshSummary(false); });
			$form.on('show_variation.wcpo', function (event, variation, allowed) {
				var variationId = form.querySelector('input.variation_id');
				if (!variationId || String(variationId.value) !== String(variation.variation_id)) { return; }
				var matches = selects.every(function (select) { var actual = variation.attributes[select.name]; return select.value !== '' && (!actual || actual === select.value); });
				if (!matches) { setPurchasable(false); return; }
				if (qtyInput) {
					var min = Math.max(parseInt(qtyInput.dataset.wcpoMin, 10) || 1, parseInt(variation.min_qty, 10) || 1), max = parseInt(qtyInput.dataset.wcpoMax, 10) || 0;
					var variationMax = parseInt(variation.max_qty, 10) || 0;
					if (variationMax > 0) { max = max > 0 ? Math.min(max, variationMax) : variationMax; }
					if (variation.is_sold_individually === 'yes') { min = max = 1; }
					qtyInput.setAttribute('min', min); qtyInput.setAttribute('max', max > 0 ? max : ''); setQuantity(qtyInput.value);
				}
				setPurchasable(!!allowed); syncButtons(); refreshSummary(false);
			});
			if (initializeVariation && window.jQuery.fn.wc_variation_form && root.dataset.wcpoVariationReady !== '1') { $form.wc_variation_form(); }
		} else { selects.forEach(function (select) { select.addEventListener('change', syncButtons); }); }
		if (sticky && window.matchMedia) {
			var actions = form.querySelector('.wcpo-actions-wrap');
			if (actions) { stickyWidgets.push({ root: root, bar: sticky, actions: actions }); }
			sticky.querySelector('.wcpo-sticky-submit').addEventListener('click', function () {
				if (pending) { return; }
				if (!purchasable || !validQuantity()) {
					root.scrollIntoView({ behavior: 'smooth', block: 'center' });
					var focus = root.querySelector('.wcpo-option:not(:disabled), .wcpo-select-field:not([hidden]) select, .wcpo-qty-input');
					if (focus) { focus.focus({ preventScroll: true }); } return;
				}
				var button = form.querySelector('.wcpo-cart-btn') || form.querySelector('.wcpo-quick-buy');
				if (button) { if (form.requestSubmit) { form.requestSubmit(button); } else { button.click(); } }
			});
			if (window.IntersectionObserver && actions) { var observer = new window.IntersectionObserver(updateSticky); observer.observe(actions); }
			updateSticky();
		}
		// Recheck stock and price only after the page was away long enough for them to change.
		function recheck() { quoteCache.clear(); clearAvailability(); refreshAvailability(true); refreshSummary(true); }
		var hiddenAt = 0;
		document.addEventListener('visibilitychange', function () {
			if (document.hidden) { hiddenAt = Date.now(); return; }
			if (hiddenAt && Date.now() - hiddenAt > 300000) { recheck(); }
			hiddenAt = 0;
		});
		window.addEventListener('pageshow', function (event) { if (event.persisted) { recheck(); } });
		// The server rendered the starting state: seed the caches so loading the page sends no request.
		var initial = null;
		try { initial = JSON.parse(form.getAttribute('data-wcpo-initial-availability') || 'null'); } catch (error) { initial = null; }
		if (initial && initial.selected && selects.every(function (select) { return (initial.selected[select.name] || '') === select.value; })) {
			availability = initial.available; matching = initial.matching;
			availabilityCache.set(JSON.stringify(chosenAttributes()), { time: Date.now(), available: initial.available, matching: initial.matching });
		}
		var stickyTotal = sticky ? sticky.querySelector('.wcpo-sticky-total') : null, initialTotal = total ? total.innerHTML : (stickyTotal ? stickyTotal.innerHTML : '');
		if (!isVariable && $form && initialTotal && validQuantity()) {
			quoteCache.set(JSON.stringify(formData(null)), { time: Date.now(), data: { unit_html: unit ? unit.innerHTML : '', total_html: initialTotal } });
		}
		refreshAvailability(false); refreshSummary(false);
	}
	function initAll(scope, initializeVariation) { (scope || document).querySelectorAll('.wcpo-widget').forEach(function (root) { initWidget(root, initializeVariation); }); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { initAll(document, false); }); }
	else { initAll(document, true); }
	if (window.jQuery) {
		window.jQuery(window).on('elementor/frontend/init', function () {
			if (window.elementorFrontend && window.elementorFrontend.hooks) { window.elementorFrontend.hooks.addAction('frontend/element_ready/wcpo-product-options.default', function ($scope) { initAll($scope[0], true); }); }
		});
	}
})();
