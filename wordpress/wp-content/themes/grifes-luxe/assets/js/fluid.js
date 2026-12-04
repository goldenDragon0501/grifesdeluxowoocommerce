/* Grifes Luxe 1.5.0 – fluid layer: reveal, banner parallax, card depth, search suggestions. No libraries.
   Decoration only: nothing here is needed to browse, add to the sacola or check out. */
(function () {
	'use strict';
	var d = document, root = d.documentElement;
	var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var fine = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
	root.classList.add('gl-fx');

	/* ---------- Reveal: only elements still below the first screen (no flash, nothing hidden for good) ---------- */
	if (!reduce && 'IntersectionObserver' in window) {
		var vh = window.innerHeight, n = 0;
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (e) {
				if (!e.isIntersecting) { return; }
				var el = e.target; el.classList.add('is-in'); io.unobserve(el);
				setTimeout(function () { el.classList.remove('gl-reveal', 'is-in'); el.style.removeProperty('--ri'); }, 1500);
			});
		}, { rootMargin: '0px 0px -6% 0px' });
		d.querySelectorAll('ul.products:not(.gl-rail__track) > li, .gl-cat, .gl-guide > *, .gl-featured').forEach(function (el) {
			if (el.getBoundingClientRect().top > vh * 0.95) { el.classList.add('gl-reveal'); el.style.setProperty('--ri', String(n++ % 4)); io.observe(el); }
		});
	}

	/* ---------- Banner stages: pointer + scroll parallax ---------- */
	var stages = [].slice.call(d.querySelectorAll('[data-gl-stage]'));
	if (!reduce && stages.length) {
		if (fine) {
			stages.forEach(function (st) {
				var host = st.parentElement;
				host.addEventListener('pointermove', function (e) {
					var r = host.getBoundingClientRect();
					st.style.setProperty('--px', ((e.clientX - r.left) / r.width * 2 - 1).toFixed(3));
					st.style.setProperty('--py', ((e.clientY - r.top) / r.height * 2 - 1).toFixed(3));
				}, { passive: true });
				host.addEventListener('pointerleave', function () { st.style.setProperty('--px', '0'); st.style.setProperty('--py', '0'); });
			});
		}
		var ticking = false;
		var onScroll = function () {
			if (ticking) { return; }
			ticking = true;
			window.requestAnimationFrame(function () {
				ticking = false;
				stages.forEach(function (st) {
					var r = st.getBoundingClientRect();
					if (r.bottom < 0 || r.top > window.innerHeight) { return; }
					var p = (r.top + r.height / 2) / window.innerHeight * 2 - 1;
					st.style.setProperty('--sy', Math.max(-1, Math.min(1, p)).toFixed(3));
				});
			});
		};
		window.addEventListener('scroll', onScroll, { passive: true });
		onScroll();
	}

	/* ---------- Card / category banner depth (mouse only) ---------- */
	if (fine && !reduce) {
		var sel = '.gl-card, a.gl-cat';
		d.addEventListener('pointermove', function (e) {
			var c = e.target.closest ? e.target.closest(sel) : null;
			if (!c) { return; }
			var r = c.getBoundingClientRect(), x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height;
			c.style.setProperty('--ry', ((x - 0.5) * 6).toFixed(2) + 'deg');
			c.style.setProperty('--rx', ((0.5 - y) * 5).toFixed(2) + 'deg');
			c.style.setProperty('--mx', (x * 100).toFixed(1) + '%');
			c.style.setProperty('--my', (y * 100).toFixed(1) + '%');
		}, { passive: true });
		d.addEventListener('pointerout', function (e) {
			var c = e.target.closest ? e.target.closest(sel) : null;
			if (c && !c.contains(e.relatedTarget)) { c.style.removeProperty('--rx'); c.style.removeProperty('--ry'); }
		});
	}

	/* ---------- Search suggestions: the store's own collections and brands (from the footer links) ---------- */
	var form = d.querySelector('.gl-search'), input = form ? form.querySelector('input[type="search"]') : null;
	if (!input) { return; }
	var norm = function (s) { return (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); };
	var esc = function (s) { var p = d.createElement('p'); p.textContent = s; return p.innerHTML; };
	var items = [], seen = {};
	d.querySelectorAll('.gl-footer__col').forEach(function (col) {
		var title = (col.querySelector('.gl-footer__title') || {}).textContent || '';
		var kind = /marca/i.test(title) ? 'Marca' : (/cole/i.test(title) ? 'Coleção' : '');
		if (!kind) { return; }
		col.querySelectorAll('a[href]').forEach(function (a) {
			var label = a.textContent.trim();
			if (!label || seen[a.href]) { return; }
			seen[a.href] = 1; items.push({ label: label, href: a.href, kind: kind });
		});
	});
	var list = d.createElement('ul'), active = -1, opts = [];
	list.className = 'gl-suggest'; list.id = 'gl-suggest'; list.setAttribute('role', 'listbox'); list.hidden = true;
	form.appendChild(list);
	input.setAttribute('role', 'combobox'); input.setAttribute('aria-autocomplete', 'list'); input.setAttribute('aria-controls', 'gl-suggest'); input.setAttribute('aria-expanded', 'false');
	var icon = function (name) { var i = d.querySelector('.gl-icon--' + name); return i ? i.outerHTML : ''; };
	function render() {
		var q = norm(input.value), html = '', k = 0;
		opts = [];
		if (q) { opts.push({ label: 'Buscar “' + input.value.trim() + '”', submit: true }); }
		var matches = items.filter(function (it) { return !q || norm(it.label).indexOf(q) > -1; }).slice(0, q ? 6 : 9);
		if (q) { html += '<li class="gl-suggest__item" role="option" id="gl-sg-0"><a href="#">' + icon('search') + '<span>' + esc(opts[0].label) + '</span></a></li>'; k = 1; }
		if (matches.length) { html += '<li class="gl-suggest__head" role="presentation">' + (q ? 'Sugestões' : 'Coleções e marcas') + '</li>'; }
		matches.forEach(function (it) {
			opts.push(it);
			var label = esc(it.label);
			if (q) { var i = norm(it.label).indexOf(q); if (i > -1) { label = esc(it.label.slice(0, i)) + '<mark>' + esc(it.label.slice(i, i + q.length)) + '</mark>' + esc(it.label.slice(i + q.length)); } }
			html += '<li class="gl-suggest__item" role="option" id="gl-sg-' + k + '"><a href="' + esc(it.href) + '">' + icon(it.kind === 'Marca' ? 'gem' : 'hanger') + '<span>' + label + '</span><small>' + it.kind + '</small></a></li>';
			k++;
		});
		list.innerHTML = html; active = -1; input.removeAttribute('aria-activedescendant');
		list.hidden = !opts.length; input.setAttribute('aria-expanded', opts.length ? 'true' : 'false');
	}
	function move(step) {
		var lis = list.querySelectorAll('.gl-suggest__item');
		if (!lis.length) { return; }
		if (active > -1) { lis[active].classList.remove('is-active'); }
		active = (active + step + lis.length) % lis.length;
		lis[active].classList.add('is-active'); input.setAttribute('aria-activedescendant', lis[active].id);
		lis[active].scrollIntoView({ block: 'nearest' });
	}
	function close() { list.hidden = true; input.setAttribute('aria-expanded', 'false'); }
	input.addEventListener('focus', render);
	input.addEventListener('input', render);
	input.addEventListener('keydown', function (e) {
		if (e.key === 'ArrowDown') { e.preventDefault(); if (list.hidden) { render(); } move(1); }
		else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
		else if (e.key === 'Escape') { close(); }
		else if (e.key === 'Enter' && active > -1 && opts[active] && !opts[active].submit) { e.preventDefault(); window.location.href = opts[active].href; }
	});
	list.addEventListener('mousedown', function (e) { e.preventDefault(); });
	list.addEventListener('click', function (e) {
		var li = e.target.closest('.gl-suggest__item'); if (!li) { return; }
		var o = opts[parseInt(li.id.replace('gl-sg-', ''), 10)];
		if (o && o.submit) { e.preventDefault(); form.submit(); }
	});
	input.addEventListener('blur', function () { setTimeout(close, 120); });
}());
