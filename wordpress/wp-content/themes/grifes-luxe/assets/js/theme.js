/* Grifes Luxe – front-end interactions (vanilla JS; jQuery only for WooCommerce variation events). */
(function () {
	'use strict';

	var doc = document;
	var body = doc.body;
	var lastFocus = null;
	var mqDesktop = window.matchMedia('(min-width: 1024px)');

	/* ---------- Layers: sidebar drawer (mobile) and search panel ---------- */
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
			body.classList.add('gl-lock');
			var first = el.querySelector('.gl-side__close');
			if (first) { setTimeout(function () { first.focus(); }, 40); }
		} else {
			el.hidden = false;
			var input = el.querySelector('input[type="search"]');
			if (input) { setTimeout(function () { input.focus(); }, 30); }
		}
		setExpanded(id, true);
	}
	function closeLayer(id) {
		var el = doc.getElementById(id);
		if (!el) { return; }
		if (id === 'gl-side') {
			el.classList.remove('is-open');
			var bd = doc.querySelector('.gl-side__backdrop');
			if (bd) { bd.hidden = true; }
			body.classList.remove('gl-lock');
		} else {
			el.hidden = true;
		}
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
		var side = doc.getElementById('gl-side');
		if (side && side.classList.contains('is-open')) { closeLayer('gl-side'); }
		var search = doc.getElementById('gl-search');
		if (search && !search.hidden) { closeLayer('gl-search'); }
	});
	// Leaving mobile layout while the drawer is open: reset.
	var onMq = function () { if (mqDesktop.matches) { var s = doc.getElementById('gl-side'); if (s && s.classList.contains('is-open')) { closeLayer('gl-side'); } } };
	if (mqDesktop.addEventListener) { mqDesktop.addEventListener('change', onMq); }

	/* ---------- Header shadow on scroll ---------- */
	var header = doc.getElementById('gl-header');
	if (header) {
		var onScroll = function () { header.classList.toggle('is-scrolled', window.scrollY > 8); };
		window.addEventListener('scroll', onScroll, { passive: true });
		onScroll();
	}

	/* ---------- Hero carousel ---------- */
	doc.querySelectorAll('[data-gl-carousel]').forEach(function (root) {
		var slides = Array.prototype.slice.call(root.querySelectorAll('.gl-hero__slide'));
		var dots = Array.prototype.slice.call(root.querySelectorAll('[data-gl-goto]'));
		var counter = root.querySelector('[data-gl-current]');
		if (slides.length < 2) { return; }
		var DURATION = 7000;
		var index = 0;
		var timer = null;
		var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		root.style.setProperty('--gl-hero-ms', DURATION + 'ms');

		function go(n) {
			index = (n + slides.length) % slides.length;
			slides.forEach(function (s, i) {
				var on = i === index;
				s.classList.toggle('is-active', on);
				if (on) { s.removeAttribute('aria-hidden'); } else { s.setAttribute('aria-hidden', 'true'); }
				s.querySelectorAll('.gl-hero__ctas a').forEach(function (a) { if (on) { a.removeAttribute('tabindex'); } else { a.setAttribute('tabindex', '-1'); } });
				if (on) { s.querySelectorAll('img[loading="lazy"]').forEach(function (img) { img.loading = 'eager'; }); }
			});
			dots.forEach(function (d, i) {
				d.classList.remove('is-active');
				d.removeAttribute('aria-current');
				if (i === index) { void d.offsetWidth; d.classList.add('is-active'); d.setAttribute('aria-current', 'true'); }
			});
			if (counter) { counter.textContent = (index + 1 < 10 ? '0' : '') + (index + 1); }
			restart();
		}
		function restart() {
			clearTimeout(timer);
			if (!reduce && !root.classList.contains('is-paused')) { timer = setTimeout(function () { go(index + 1); }, DURATION); }
		}
		root.addEventListener('click', function (e) {
			if (e.target.closest('[data-gl-prev]')) { go(index - 1); }
			if (e.target.closest('[data-gl-next]')) { go(index + 1); }
			var d = e.target.closest('[data-gl-goto]');
			if (d) { go(parseInt(d.getAttribute('data-gl-goto'), 10)); }
		});
		root.addEventListener('mouseenter', function () { root.classList.add('is-paused'); clearTimeout(timer); });
		root.addEventListener('mouseleave', function () { root.classList.remove('is-paused'); restart(); });
		root.addEventListener('focusin', function () { root.classList.add('is-paused'); clearTimeout(timer); });
		root.addEventListener('focusout', function (e) { if (!root.contains(e.relatedTarget)) { root.classList.remove('is-paused'); restart(); } });
		doc.addEventListener('visibilitychange', function () { if (doc.hidden) { clearTimeout(timer); } else { restart(); } });
		var x0 = null;
		root.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
		root.addEventListener('touchend', function (e) {
			if (x0 === null) { return; }
			var dx = e.changedTouches[0].clientX - x0;
			if (Math.abs(dx) > 45) { go(index + (dx < 0 ? 1 : -1)); }
			x0 = null;
		}, { passive: true });
		if (reduce) { root.classList.add('is-paused'); }
		restart();
	});

	/* ---------- Showcase tabs (filter already-loaded real products by visual group) ---------- */
	doc.querySelectorAll('[data-gl-showcase]').forEach(function (box) {
		var tabs = box.querySelectorAll('[data-gl-filter]');
		var cards = box.querySelectorAll('ul.products > li');
		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				var key = tab.getAttribute('data-gl-filter');
				tabs.forEach(function (t) { t.setAttribute('aria-selected', t === tab ? 'true' : 'false'); });
				cards.forEach(function (c) {
					var groups = (c.getAttribute('data-groups') || '').split(' ');
					c.hidden = !!key && groups.indexOf(key) === -1;
				});
			});
		});
	});

	/* ---------- Variation buttons (mirror the native WooCommerce selects) ---------- */
	function sync(select, group) {
		var available = {};
		Array.prototype.forEach.call(select.options, function (o) { if (o.value) { available[o.value] = !o.disabled; } });
		group.querySelectorAll('.gl-swatch').forEach(function (b) {
			var v = b.dataset.value;
			b.setAttribute('aria-pressed', select.value === v ? 'true' : 'false');
			b.disabled = Object.prototype.hasOwnProperty.call(available, v) ? !available[v] : true;
		});
	}
	function syncAll(form) {
		form.querySelectorAll('table.variations .has-swatches').forEach(function (cell) {
			var s = cell.querySelector('select');
			var g = cell.querySelector('.gl-swatches');
			if (s && g) { sync(s, g); }
		});
	}
	function buildSwatches(form) {
		form.querySelectorAll('table.variations select').forEach(function (select) {
			var cell = select.closest('td');
			if (!cell || cell.querySelector('.gl-swatches')) { return; }
			var group = doc.createElement('div');
			group.className = 'gl-swatches';
			group.setAttribute('role', 'group');
			var label = form.querySelector('label[for="' + select.id + '"]');
			if (label) { group.setAttribute('aria-label', label.textContent.trim()); }
			Array.prototype.forEach.call(select.options, function (opt) {
				if (!opt.value) { return; }
				var b = doc.createElement('button');
				b.type = 'button';
				b.className = 'gl-swatch';
				b.textContent = opt.textContent;
				b.dataset.value = opt.value;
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
	}
	doc.querySelectorAll('form.variations_form').forEach(function (form) {
		buildSwatches(form);
		if (window.jQuery) {
			window.jQuery(form).on('woocommerce_update_variation_values reset_data found_variation', function () { syncAll(form); });
		}
		form.addEventListener('change', function () { syncAll(form); });
	});
})();
