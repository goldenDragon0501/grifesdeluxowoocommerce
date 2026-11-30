/* Grifes Luxe – front-end interactions (vanilla JS; jQuery only for WooCommerce variation events). */
(function () {
	'use strict';

	var doc = document;
	var body = doc.body;
	var lastFocus = null;

	/* ---------- Overlays: drawer, search, filters ---------- */
	function openLayer(id, trigger) {
		var el = doc.getElementById(id);
		if (!el) { return; }
		lastFocus = trigger || doc.activeElement;
		if (el.classList.contains('gl-filters')) {
			el.classList.add('is-open');
			var bd = doc.querySelector('.gl-filters__backdrop');
			if (bd) { bd.hidden = false; }
		} else {
			el.hidden = false;
		}
		if (id !== 'gl-search') { body.classList.add('gl-lock'); }
		doc.querySelectorAll('[aria-controls="' + id + '"]').forEach(function (b) { b.setAttribute('aria-expanded', 'true'); });
		var focusable = el.querySelector('input[type="search"], button, a[href]');
		if (focusable) { setTimeout(function () { focusable.focus(); }, 30); }
	}

	function closeLayer(id) {
		var el = doc.getElementById(id);
		if (!el) { return; }
		if (el.classList.contains('gl-filters')) {
			el.classList.remove('is-open');
			var bd = doc.querySelector('.gl-filters__backdrop');
			if (bd) { bd.hidden = true; }
		} else {
			el.hidden = true;
		}
		body.classList.remove('gl-lock');
		doc.querySelectorAll('[aria-controls="' + id + '"]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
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
		['gl-search', 'gl-drawer', 'gl-filters'].forEach(function (id) {
			var el = doc.getElementById(id);
			if (el && (!el.hidden && !el.classList.contains('gl-filters') || el.classList.contains('is-open'))) { closeLayer(id); }
		});
	});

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
		if (slides.length < 2) { return; }
		var DURATION = 6500;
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
			});
			dots.forEach(function (d, i) {
				d.classList.remove('is-active');
				d.removeAttribute('aria-current');
				if (i === index) { void d.offsetWidth; d.classList.add('is-active'); d.setAttribute('aria-current', 'true'); }
			});
			restart();
		}
		function restart() {
			clearTimeout(timer);
			if (!reduce && !root.classList.contains('is-paused')) { timer = setTimeout(function () { go(index + 1); }, DURATION); }
		}
		function pause() { root.classList.add('is-paused'); clearTimeout(timer); }
		function resume() { root.classList.remove('is-paused'); restart(); }

		root.addEventListener('click', function (e) {
			if (e.target.closest('[data-gl-prev]')) { go(index - 1); }
			if (e.target.closest('[data-gl-next]')) { go(index + 1); }
			var d = e.target.closest('[data-gl-goto]');
			if (d) { go(parseInt(d.getAttribute('data-gl-goto'), 10)); }
		});
		root.addEventListener('mouseenter', pause);
		root.addEventListener('mouseleave', resume);
		root.addEventListener('focusin', pause);
		root.addEventListener('focusout', function (e) { if (!root.contains(e.relatedTarget)) { resume(); } });
		doc.addEventListener('visibilitychange', function () { if (doc.hidden) { clearTimeout(timer); } else { restart(); } });

		// Touch swipe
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

	/* ---------- Product rails ---------- */
	doc.querySelectorAll('[data-gl-rail]').forEach(function (rail) {
		var track = rail.querySelector('.gl-rail__track');
		var prev = rail.querySelector('[data-gl-rail-prev]');
		var next = rail.querySelector('[data-gl-rail-next]');
		if (!track) { return; }
		function step() { var item = track.querySelector('li'); return item ? item.getBoundingClientRect().width + 24 : track.clientWidth; }
		function update() {
			if (prev) { prev.disabled = track.scrollLeft <= 2; }
			if (next) { next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 2; }
		}
		if (prev) { prev.addEventListener('click', function () { track.scrollBy({ left: -step(), behavior: 'smooth' }); }); }
		if (next) { next.addEventListener('click', function () { track.scrollBy({ left: step(), behavior: 'smooth' }); }); }
		track.addEventListener('scroll', update, { passive: true });
		window.addEventListener('resize', update);
		update();
	});

	/* ---------- Variation buttons (mirror the native WooCommerce selects) ---------- */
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
					select.dispatchEvent(new Event('change', { bubbles: true }));
					if (window.jQuery) { window.jQuery(select).trigger('change'); }
					sync(select, group);
				});
				group.appendChild(b);
			});
			cell.insertBefore(group, select);
			cell.classList.add('has-swatches');
		});
	}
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
		form.querySelectorAll('table.variations td.has-swatches').forEach(function (cell) {
			var s = cell.querySelector('select');
			var g = cell.querySelector('.gl-swatches');
			if (s && g) { sync(s, g); }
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
