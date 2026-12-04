/* Grifes Luxe – storefront interactions (vanilla JS; jQuery only for WooCommerce events). */
(function () {
	'use strict';

	var doc = document;
	var body = doc.body;
	var cfg = window.grifesLuxe || { i18n: {} };
	var t = cfg.i18n || {};
	var lastFocus = null;
	var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	/* ---------- Layers: sidebar drawer (mobile) + favourites drawer ---------- */
	function setExpanded(id, on) {
		doc.querySelectorAll('[aria-controls="' + id + '"]').forEach(function (b) { b.setAttribute('aria-expanded', on ? 'true' : 'false'); });
	}
	function openLayer(id, trigger) {
		var el = doc.getElementById(id);
		if (!el) { return; }
		lastFocus = trigger || doc.activeElement;
		if (id === 'gl-side') {
			el.classList.add('is-open');
			var bd = doc.querySelector('.gl-side__backdrop');
			if (bd) { bd.hidden = false; }
		} else {
			el.hidden = false;
			requestAnimationFrame(function () { el.classList.add('is-open'); });
			if (id === 'gl-favs') { renderFavs(); }
		}
		body.classList.add('gl-lock');
		setExpanded(id, true);
		var f = el.querySelector('[data-gl-close]:not([class*="backdrop"]), .gl-side__close');
		if (f) { setTimeout(function () { f.focus(); }, 60); }
	}
	function closeLayer(id) {
		var el = doc.getElementById(id);
		if (!el) { return; }
		el.classList.remove('is-open');
		if (id === 'gl-side') {
			var bd = doc.querySelector('.gl-side__backdrop');
			if (bd) { bd.hidden = true; }
		} else {
			setTimeout(function () { el.hidden = true; }, reduce ? 0 : 300);
		}
		body.classList.remove('gl-lock');
		setExpanded(id, false);
		if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
	}
	doc.addEventListener('click', function (e) {
		var open = e.target.closest('[data-gl-open]');
		if (open) { e.preventDefault(); openLayer(open.getAttribute('data-gl-open'), open); return; }
		var close = e.target.closest('[data-gl-close]');
		if (close) { e.preventDefault(); closeLayer(close.getAttribute('data-gl-close')); }
	});
	doc.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') { return; }
		['gl-side', 'gl-favs'].forEach(function (id) { var el = doc.getElementById(id); if (el && el.classList.contains('is-open')) { closeLayer(id); } });
		closeAllQuick();
	});
	var mq = window.matchMedia('(min-width: 1024px)');
	if (mq.addEventListener) { mq.addEventListener('change', function () { var s = doc.getElementById('gl-side'); if (mq.matches && s && s.classList.contains('is-open')) { closeLayer('gl-side'); } }); }

	/* ---------- Header shadow ---------- */
	var header = doc.getElementById('gl-header');
	if (header) {
		var onScroll = function () { header.classList.toggle('is-scrolled', window.scrollY > 4); };
		window.addEventListener('scroll', onScroll, { passive: true });
		onScroll();
	}

	/* ---------- Hero carousel ---------- */
	doc.querySelectorAll('[data-gl-carousel]').forEach(function (root) {
		var slides = [].slice.call(root.querySelectorAll('.gl-hero__slide'));
		var dots = [].slice.call(root.querySelectorAll('[data-gl-goto]'));
		if (slides.length < 2) { return; }
		var index = 0, timer = null, DURATION = 6500;
		function go(n) {
			index = (n + slides.length) % slides.length;
			slides.forEach(function (s, i) {
				var on = i === index;
				s.classList.toggle('is-active', on);
				if (on) { s.removeAttribute('aria-hidden'); } else { s.setAttribute('aria-hidden', 'true'); }
				s.querySelectorAll('a').forEach(function (a) { if (on) { a.removeAttribute('tabindex'); } else { a.setAttribute('tabindex', '-1'); } });
				if (on) { s.querySelectorAll('img[loading="lazy"]').forEach(function (img) { img.loading = 'eager'; }); }
			});
			dots.forEach(function (d, i) { d.classList.toggle('is-active', i === index); if (i === index) { d.setAttribute('aria-current', 'true'); } else { d.removeAttribute('aria-current'); } });
			restart();
		}
		function restart() { clearTimeout(timer); if (!reduce && !root.classList.contains('is-paused')) { timer = setTimeout(function () { go(index + 1); }, DURATION); } }
		root.addEventListener('click', function (e) {
			if (e.target.closest('[data-gl-prev]')) { go(index - 1); }
			if (e.target.closest('[data-gl-next]')) { go(index + 1); }
			var d = e.target.closest('[data-gl-goto]');
			if (d) { go(parseInt(d.getAttribute('data-gl-goto'), 10)); }
		});
		['mouseenter', 'focusin'].forEach(function (ev) { root.addEventListener(ev, function () { root.classList.add('is-paused'); clearTimeout(timer); }); });
		root.addEventListener('mouseleave', function () { root.classList.remove('is-paused'); restart(); });
		root.addEventListener('focusout', function (e) { if (!root.contains(e.relatedTarget)) { root.classList.remove('is-paused'); restart(); } });
		doc.addEventListener('visibilitychange', function () { if (doc.hidden) { clearTimeout(timer); } else { restart(); } });
		var x0 = null;
		root.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
		root.addEventListener('touchend', function (e) { if (x0 === null) { return; } var dx = e.changedTouches[0].clientX - x0; if (Math.abs(dx) > 45) { go(index + (dx < 0 ? 1 : -1)); } x0 = null; }, { passive: true });
		restart();
	});

	/* ---------- Product rail (featured carousel) ---------- */
	doc.querySelectorAll('[data-gl-rail]').forEach(function (rail) {
		var track = rail.querySelector('.gl-rail__track');
		var prev = rail.querySelector('[data-gl-rail-prev]');
		var next = rail.querySelector('[data-gl-rail-next]');
		if (!track) { return; }
		function step() { var li = track.querySelector('li'); return li ? (li.getBoundingClientRect().width + 14) * Math.max(1, Math.floor(track.clientWidth / (li.getBoundingClientRect().width + 14))) : track.clientWidth; }
		function update() {
			if (prev) { prev.disabled = track.scrollLeft <= 2; }
			if (next) { next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 2; }
		}
		if (prev) { prev.addEventListener('click', function () { track.scrollBy({ left: -step(), behavior: reduce ? 'auto' : 'smooth' }); }); }
		if (next) { next.addEventListener('click', function () { track.scrollBy({ left: step(), behavior: reduce ? 'auto' : 'smooth' }); }); }
		track.addEventListener('scroll', update, { passive: true });
		window.addEventListener('resize', update);
		update();
	});

	/* ---------- Cart count ---------- */
	function setCartCount(n) {
		doc.querySelectorAll('.gl-cart-count').forEach(function (el) {
			el.textContent = n;
			el.classList.toggle('is-empty', !n);
			if (!reduce) { el.classList.remove('is-bump'); void el.offsetWidth; el.classList.add('is-bump'); }
		});
	}
	if (window.jQuery) {
		// Also after the classic cart's "Atualizar" / remove / undo (the header badge is outside the replaced form).
		window.jQuery(doc.body).on('added_to_cart removed_from_cart updated_cart_totals updated_wc_div', function () { refreshCartCount(); });
	}
	function refreshCartCount() {
		if (!cfg.storeApi) { return; }
		fetch(cfg.storeApi + 'cart', { credentials: 'same-origin', headers: { Nonce: cfg.nonce } })
			.then(function (r) { return r.json(); }).then(function (c) { if (c && typeof c.items_count === 'number') { setCartCount(c.items_count); } }).catch(function () {});
	}

	/* ---------- Quick add (Store API; variable products require a size first) ---------- */
	function closeAllQuick() { doc.querySelectorAll('.gl-qa').forEach(function (q) { q.remove(); }); }
	function toast(msg, ok) {
		var el = doc.querySelector('.gl-toast');
		if (!el) { el = doc.createElement('div'); el.className = 'gl-toast'; el.setAttribute('role', 'status'); body.appendChild(el); }
		el.innerHTML = '';
		var p = doc.createElement('span'); p.textContent = msg; el.appendChild(p);
		if (ok && cfg.cartUrl) { var a = doc.createElement('a'); a.href = cfg.cartUrl; a.textContent = t.viewCart || 'Ver sacola'; el.appendChild(a); }
		el.classList.toggle('is-error', !ok);
		el.classList.add('is-visible');
		clearTimeout(el._t); el._t = setTimeout(function () { el.classList.remove('is-visible'); }, 4200);
	}
	function addToCart(btn, payload) {
		var label = btn.querySelector('span');
		var orig = label ? label.textContent : '';
		btn.disabled = true; btn.classList.add('is-loading');
		if (label) { label.textContent = t.adding || '…'; }
		fetch(cfg.storeApi + 'cart/add-item', {
			method: 'POST', credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', Nonce: cfg.nonce },
			body: JSON.stringify(payload)
		}).then(function (r) {
			var n = r.headers.get('Nonce'); if (n) { cfg.nonce = n; }
			return r.json().then(function (j) { return { ok: r.ok, data: j }; });
		}).then(function (res) {
			if (!res.ok) { throw new Error((res.data && res.data.message) || 'error'); }
			setCartCount(res.data.items_count || 0);
			closeAllQuick();
			btn.classList.add('is-done');
			toast(t.added || 'Adicionado', true);
			if (cfg.goCart && cfg.cartUrl) { setTimeout(function () { window.location.href = cfg.cartUrl; }, 350); return; }
			if (window.jQuery) { window.jQuery(doc.body).trigger('wc_fragment_refresh'); }
		}).catch(function (err) {
			var div = doc.createElement('div'); div.innerHTML = err.message || '';
			toast(div.textContent || t.error, false);
		}).finally(function () {
			btn.disabled = false; btn.classList.remove('is-loading');
			if (label) { label.textContent = orig; }
			setTimeout(function () { btn.classList.remove('is-done'); }, 1600);
		});
	}
	doc.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-gl-add]');
		if (btn) {
			e.preventDefault();
			var qa = {}; try { qa = JSON.parse(btn.getAttribute('data-gl-qa')); } catch (er) { /* noop */ }
			var id = parseInt(btn.getAttribute('data-gl-add'), 10);
			if (qa.type === 'simple') { addToCart(btn, { id: id, quantity: 1 }); return; }
			if (qa.type !== 'variable') { return; }
			var card = btn.closest('.gl-card');
			var existing = card.querySelector('.gl-qa');
			closeAllQuick();
			if (existing) { return; }
			var box = doc.createElement('div');
			box.className = 'gl-qa'; box.setAttribute('role', 'group'); box.setAttribute('aria-label', (t.choose || 'Escolha') + ' – ' + (card.querySelector('.gl-card__title') || {}).textContent);
			var head = doc.createElement('p'); head.className = 'gl-qa__label'; head.textContent = qa.label || t.choose; box.appendChild(head);
			var x = doc.createElement('button'); x.type = 'button'; x.className = 'gl-qa__close'; x.setAttribute('aria-label', t.close || 'Fechar'); x.innerHTML = '&times;'; x.addEventListener('click', closeAllQuick); box.appendChild(x);
			var opts = doc.createElement('div'); opts.className = 'gl-qa__opts';
			(qa.options || []).forEach(function (o) {
				var b = doc.createElement('button'); b.type = 'button'; b.className = 'gl-qa__opt'; b.textContent = o.label;
				if (!o.stock) { b.disabled = true; b.setAttribute('aria-label', o.label + ' – ' + (t.soldOut || 'esgotado')); }
				b.addEventListener('click', function () {
					addToCart(btn, { id: o.id, quantity: 1, variation: [{ attribute: qa.label || o.key, value: o.value }] });
				});
				opts.appendChild(b);
			});
			box.appendChild(opts);
			card.querySelector('.gl-card__media').appendChild(box);
			var first = opts.querySelector('button:not([disabled])'); if (first) { first.focus(); }
			return;
		}
		if (!e.target.closest('.gl-qa')) { closeAllQuick(); }
	});

	/* ---------- Favourites (stored in this browser only) ---------- */
	var FKEY = 'gl-favs';
	function getFavs() { try { return JSON.parse(localStorage.getItem(FKEY)) || []; } catch (e) { return []; } }
	function setFavs(list) { try { localStorage.setItem(FKEY, JSON.stringify(list)); } catch (e) { /* private mode */ } syncFavs(); }
	function syncFavs() {
		var list = getFavs();
		doc.querySelectorAll('[data-gl-fav]').forEach(function (b) { b.setAttribute('aria-pressed', list.indexOf(parseInt(b.getAttribute('data-gl-fav'), 10)) > -1 ? 'true' : 'false'); });
		doc.querySelectorAll('.gl-fav-count').forEach(function (c) { c.textContent = list.length; c.classList.toggle('is-empty', !list.length); });
	}
	doc.addEventListener('click', function (e) {
		var b = e.target.closest('[data-gl-fav]');
		if (!b) { return; }
		e.preventDefault();
		var id = parseInt(b.getAttribute('data-gl-fav'), 10), list = getFavs(), i = list.indexOf(id);
		if (i > -1) { list.splice(i, 1); } else { list.unshift(id); }
		setFavs(list.slice(0, 60));
		if (b.closest('#gl-favs')) { renderFavs(); }
	});
	function renderFavs() {
		var box = doc.querySelector('[data-gl-favs-list]');
		if (!box) { return; }
		var list = getFavs();
		if (!list.length || !cfg.storeApi) { box.innerHTML = '<p class="gl-favs__empty"></p>'; box.firstChild.textContent = t.favEmpty || ''; return; }
		fetch(cfg.storeApi + 'products?per_page=60&include=' + list.join(','), { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (items) {
				box.innerHTML = '';
				var ul = doc.createElement('ul'); ul.className = 'gl-favs__list';
				list.forEach(function (id) {
					var p = (items || []).filter(function (x) { return x.id === id; })[0];
					if (!p) { return; }
					var li = doc.createElement('li');
					var img = p.images && p.images[0] ? '<img src="' + p.images[0].thumbnail + '" alt="" loading="lazy">' : '';
					li.innerHTML = '<a href="' + p.permalink + '">' + img + '<span><strong></strong><em class="price">' + (p.price_html || '') + '</em></span></a>' +
						'<button type="button" class="gl-favs__rm" data-gl-fav="' + p.id + '" aria-pressed="true">' + (t.remove || 'Remover') + '</button>';
					li.querySelector('strong').textContent = p.name;
					ul.appendChild(li);
				});
				box.appendChild(ul);
			}).catch(function () {});
	}
	syncFavs();

	/* ---------- Product page: size buttons mirroring the native WooCommerce selects ---------- */
	function sync(select, group) {
		var available = {};
		[].forEach.call(select.options, function (o) { if (o.value) { available[o.value] = !o.disabled; } });
		group.querySelectorAll('.gl-swatch').forEach(function (b) {
			var v = b.dataset.value;
			b.setAttribute('aria-pressed', select.value === v ? 'true' : 'false');
			b.disabled = Object.prototype.hasOwnProperty.call(available, v) ? !available[v] : true;
		});
	}
	function syncAll(form) { form.querySelectorAll('table.variations .has-swatches').forEach(function (c) { var s = c.querySelector('select'), g = c.querySelector('.gl-swatches'); if (s && g) { sync(s, g); } }); }
	/* Disabled "Adicionar à sacola" says why (until a size/option is chosen). */
	doc.querySelectorAll('form.variations_form').forEach(function (form) {
		var btn = form.querySelector('.single_add_to_cart_button'), wrap = form.querySelector('.woocommerce-variation-add-to-cart');
		if (!btn || !wrap) { return; }
		var hint = doc.createElement('p'); hint.className = 'gl-choose-hint'; hint.setAttribute('aria-live', 'polite');
		var lbl = form.querySelector('table.variations th.label label');
		hint.textContent = (t.chooseHint || 'Escolha o %s para adicionar à sacola.').replace('%s', lbl ? lbl.textContent.trim().toLowerCase() : 'tamanho');
		wrap.insertBefore(hint, wrap.firstChild);
		function upd() { hint.hidden = !btn.classList.contains('wc-variation-selection-needed'); }
		upd(); new MutationObserver(upd).observe(btn, { attributes: true, attributeFilter: ['class'] });
	});
	doc.querySelectorAll('form.variations_form').forEach(function (form) {
		form.querySelectorAll('table.variations select').forEach(function (select) {
			var cell = select.closest('td');
			if (!cell || cell.querySelector('.gl-swatches')) { return; }
			var group = doc.createElement('div'); group.className = 'gl-swatches'; group.setAttribute('role', 'group');
			var label = form.querySelector('label[for="' + select.id + '"]'); if (label) { group.setAttribute('aria-label', label.textContent.trim()); }
			[].forEach.call(select.options, function (opt) {
				if (!opt.value) { return; }
				var b = doc.createElement('button'); b.type = 'button'; b.className = 'gl-swatch'; b.textContent = opt.textContent; b.dataset.value = opt.value;
				b.setAttribute('aria-pressed', select.value === opt.value ? 'true' : 'false');
				b.addEventListener('click', function () {
					select.value = select.value === opt.value ? '' : opt.value;
					if (window.jQuery) { window.jQuery(select).trigger('change'); } else { select.dispatchEvent(new Event('change', { bubbles: true })); }
					sync(select, group);
				});
				group.appendChild(b);
			});
			cell.insertBefore(group, select);
			cell.classList.add('has-swatches');
		});
		if (window.jQuery) { window.jQuery(form).on('woocommerce_update_variation_values reset_data found_variation', function () { syncAll(form); }); }
		form.addEventListener('change', function () { syncAll(form); });
	});
})();
