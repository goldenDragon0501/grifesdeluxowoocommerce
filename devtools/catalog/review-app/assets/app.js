/* Grifes de Luxo - Central de Seleção de Produtos. Vanilla JS, no external code (CSP script-src 'self'). */
(function () {
  'use strict';
  var BASE = document.body.getAttribute('data-base');
  var MODE = document.body.getAttribute('data-mode');           // 'cliente' | 'admin'
  var S = null;                                                 // server state
  var P = {}, PH = {}, OWN = {};                                // products by id, photos by id, photo -> product
  var V = { tab: MODE === 'admin' ? 'admin' : 'produtos', cat: 'todos', brand: '', sit: '', day: '', sort: 'recentes', q: '', limit: 40, plimit: 90, pcat: '', open: null, sel: null, atab: 'alteracoes', afil: 'pendente', awho: '' };
  var pending = {};                                             // product id -> {field: {old, new}}
  var timer = null, saving = false, saveState = '';
  var POS = ['Frente', 'Verso ou lateral', 'Interior', 'Detalhes'];
  var NAV = [['todos', 'Todos os produtos'], ['Bolsas', 'Bolsas', 1], ['Óculos', 'Óculos', 1], ['Sapatos', 'Sapatos'], ['Mochilas', 'Mochilas'],
    ['Jaquetas', 'Jaquetas'], ['Roupas', 'Roupas'], ['Outros acessórios', 'Outros acessórios'], ['marca', 'Marca a confirmar'],
    ['selecionados', 'Produtos selecionados'], ['rejeitados', 'Produtos rejeitados']];
  var SIT = [['', 'Todas as situações'], ['ia', 'Preparados pela IA'], ['selecionados', 'Selecionados pela cliente'], ['corrigidos', 'Com informações corrigidas'],
    ['aguardando', 'Aguardando informações'], ['descartados', 'Descartados'], ['naorevisados', 'Ainda não revisados']];
  var AVAIL = ['', 'Disponível', 'Sob encomenda', 'Indisponível', 'A confirmar com o fornecedor'];
  var REQ = ['Gucci', 'Louis Vuitton', 'Prada', 'Hermès'];
  var FL = { name: 'Nome', brand: 'Marca', model: 'Modelo', category: 'Categoria', colour: 'Cor', size: 'Tamanho', material: 'Material', width: 'Largura', height: 'Altura', depth: 'Profundidade',
    description: 'Descrição', supplier: 'Fornecedor', availability: 'Disponibilidade', price: 'Preço de venda', priority: 'Prioridade de venda', notes: 'Observações', status: 'Situação',
    photos: 'Fotos', merged_into: 'Juntado a', merged_from: 'Juntou', dup_of: 'Duplicado de', photo_notes: 'Observações de fotos', confirmed: 'Confirmações', produto: 'Produto', split_from: 'Separado de', photos_before_merge: 'Fotos antes de juntar' };
  var STL = { pendente: 'Pendente', selecionado: 'Selecionado', corrigir: 'A corrigir', rejeitado: 'Descartado', mesclado: 'Juntado' };

  // ------------------------------------------------------------------ helpers
  function h(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function $(sel, el) { return (el || document).querySelector(sel); }
  function $$(sel, el) { return Array.prototype.slice.call((el || document).querySelectorAll(sel)); }
  function thumb(f) { return BASE + '/img/t/' + encodeURIComponent(f); }
  function orig(f) { return BASE + '/img/o/' + encodeURIComponent(f); }
  function fmtDay(s) { if (!s) return ''; var d = s.slice(0, 10).split('-'); return d[2] + '/' + d[1] + '/' + d[0]; }
  function fmtTs(s) { if (!s) return ''; var d = new Date(s); return isNaN(d) ? s : d.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }); }
  function toast(msg, err) {
    var t = document.createElement('div'); t.className = 'toast' + (err ? ' err' : ''); t.textContent = msg; document.body.appendChild(t);
    setTimeout(function () { t.remove(); }, err ? 5200 : 2600);
  }
  function api(path, body, isForm) {
    var o = { method: body ? 'POST' : 'GET', credentials: 'same-origin', headers: {} };
    if (body) { o.headers['X-CSRF'] = S ? S.csrf : ''; if (isForm) o.body = body; else { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); } }
    return fetch(BASE + path, o).then(function (r) {
      if (r.status === 401) { location.reload(); throw new Error('login'); }
      return r.json().then(function (j) { j._status = r.status; return j; });
    });
  }
  function active(p) { return p && p.d.status !== 'mesclado'; }
  function pubOf(p) { var m = ''; p.d.photos.forEach(function (f) { var x = PH[f]; if (x && x.pub && (!m || x.pub < m)) m = x.pub; }); return m; }
  function rebuildOwners() { OWN = {}; Object.keys(P).forEach(function (id) { var p = P[id]; if (active(p)) p.d.photos.forEach(function (f) { OWN[f] = id; }); }); }
  function conf(p, k) { var c = p.d.confirmed || {}, t = p.d.touched || {}; return !!(c[k] || t[k]); }
  function brandSure(p) { return conf(p, 'brand') || (p.d.brand && p.ai.brand_basis === 'lida na foto' && p.d.brand === p.ai.brand); }
  function measuresSure(p) { return conf(p, 'measures') || ((p.d.touched || {}).width && (p.d.touched || {}).height && (p.d.touched || {}).depth); }
  function flags(p) {
    var f = [];
    if (!brandSure(p)) f.push(['brand', 'Marca a confirmar']);
    if (!conf(p, 'model')) f.push(['model', 'Modelo a confirmar']);
    if (!measuresSure(p)) f.push(['measures', 'Medidas a confirmar']);
    if (!conf(p, 'photos')) f.push(['photos', 'Fotos a conferir']);
    return f;
  }
  function clientEdited(p) { var t = p.d.touched || {}; return Object.keys(t).some(function (k) { return t[k] === 'cliente' && EDIT.indexOf(k) >= 0; }); }
  var EDIT = ['name', 'brand', 'model', 'category', 'colour', 'size', 'material', 'width', 'height', 'depth', 'description', 'supplier', 'availability', 'price', 'priority', 'notes'];
  function discarded(p) { return p.d.status === 'rejeitado' || p.d.priority === 'Não quero cadastrar'; }
  function sit(p, s) {
    switch (s) {
      case 'ia': return !p.d.reviewed && p.d.status === 'pendente';
      case 'selecionados': return p.d.status === 'selecionado';
      case 'corrigidos': return clientEdited(p);
      case 'aguardando': return p.d.status === 'corrigir' || (p.d.status === 'selecionado' && (!p.d.price || !p.d.supplier || !measuresSure(p) || !brandSure(p)));
      case 'descartados': return discarded(p);
      case 'naorevisados': return !p.d.reviewed;
    }
    return true;
  }
  function catOf(p) { return p.d.category || p.ai.category || ''; }
  function title(p) { return p.d.name || p.ai.name || ((catOf(p) || 'Produto') + ' ' + p.id); }

  // ------------------------------------------------------------------ image loader
  // Every <img data-src> loads when it comes near the screen, at most 6 at a time, with retries: the free tunnel
  // answers bursts of parallel requests with HTTP 429, and slow phone connections benefit from a short queue.
  var IQ = [], busy = 0, io = null;
  function pumpImgs() {
    while (busy < 6 && IQ.length) {
      var im = IQ.shift(); if (!im.isConnected || !im.getAttribute('data-src') || im.getAttribute('data-l')) continue;
      im.setAttribute('data-l', '1'); busy++; loadImg(im, 0);
    }
  }
  function loadImg(im, n) {
    var src = im.getAttribute('data-src');
    im.onload = function () { im.removeAttribute('data-src'); busy--; pumpImgs(); };
    im.onerror = function () {
      busy--;
      if (n < 4 && im.isConnected) setTimeout(function () { busy++; loadImg(im, n + 1); }, 700 * (n + 1) + Math.random() * 400);
      pumpImgs();
    };
    im.src = n ? src + (src.indexOf('?') < 0 ? '?' : '&') + 'r=' + n : src;
  }
  function scanImgs() {
    if (!io) io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { io.unobserve(e.target); IQ.push(e.target); } }); pumpImgs(); }, { rootMargin: '500px' });
    $$('img[data-src]:not([data-q])').forEach(function (i) { i.setAttribute('data-q', '1'); io.observe(i); });
  }
  var scanT = null;
  new MutationObserver(function () { clearTimeout(scanT); scanT = setTimeout(scanImgs, 30); }).observe(document.body, { childList: true, subtree: true });

  // ------------------------------------------------------------------ load
  function load() {
    return api('/api/state').then(function (j) {
      if (j.error) throw new Error(j.error);
      S = j; P = {}; PH = {};
      j.products.forEach(function (p) { P[p.id] = p; });
      j.photos.forEach(function (x) { PH[x.id] = x; });
      rebuildOwners();
    });
  }
  function applyServer(list) {
    (list || []).forEach(function (u) {
      if (u.deleted) { delete P[u.id]; return; }
      if (P[u.id]) { P[u.id].d = u.d; P[u.id].v = u.v; P[u.id].updated_at = u.updated_at; }
      else { P[u.id] = { id: u.id, origin: 'Criado na revisão', v: u.v, d: u.d, ai: { brand: '', brand_basis: '', model: '', colour: '', sizes: [], references: [], research_note: 'Produto criado durante a revisão.' }, updated_at: u.updated_at }; }
    });
    rebuildOwners();
  }
  function act(body, okMsg) {
    return flush().then(function () { return api('/api/action', body); }).then(function (j) {
      if (j.error) { toast(j.error, true); if (j._status === 409) return refreshAll(); return; }
      applyServer(j.products); S.undo = { id: j.batch }; toast(okMsg || 'Salvo ✓'); render();
      return j;
    }).catch(function (e) { if (e.message !== 'login') toast('Sem conexão. Tente de novo.', true); });
  }
  function refreshAll() { return load().then(render); }

  // ------------------------------------------------------------------ saving (autosave + explicit)
  function setSave(s) {
    saveState = s; var el = $('#saveState'); if (el) { el.textContent = s; el.className = 'save' + (/Erro|Sem/.test(s) ? ' err' : ''); }
    var m = $('#footMsg'); if (m) m.textContent = s;
  }
  function queue(id, field, value) {
    var p = P[id]; if (!p) return;
    pending[id] = pending[id] || {};
    var old = pending[id][field] ? pending[id][field].old : (field === 'confirmed' ? null : (p.d[field] || ''));
    pending[id][field] = { old: old, new: value };
    setSave('Alterações não salvas…');
    clearTimeout(timer); timer = setTimeout(flush, 1400);
  }
  function flush(force) {
    clearTimeout(timer);
    var ids = Object.keys(pending);
    if (!ids.length) return Promise.resolve(true);
    if (saving) return new Promise(function (r) { setTimeout(function () { r(flush(force)); }, 300); });
    saving = true; setSave('Salvando…');
    var chain = Promise.resolve(true);
    ids.forEach(function (id) {
      var fields = pending[id]; delete pending[id];
      chain = chain.then(function (okSoFar) {
        return api('/api/save', { id: id, fields: fields, force: !!force }).then(function (j) {
          if (j._status === 409 && j.conflict) { applyServer(j.products); conflictDialog(id, fields, j.conflict); return false; }
          if (j.error) { toast(j.error, true); pending[id] = Object.assign(fields, pending[id] || {}); return false; }
          applyServer(j.products); S.undo = { id: j.batch };
          return okSoFar;
        }).catch(function () { pending[id] = Object.assign(fields, pending[id] || {}); return false; });
      });
    });
    return chain.then(function (ok) {
      saving = false;
      setSave(Object.keys(pending).length ? 'Erro ao salvar — tentando de novo' : (ok ? 'Salvo ✓ ' + new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }) : saveState));
      if (Object.keys(pending).length) { clearTimeout(timer); timer = setTimeout(flush, 5000); }
      refreshOpenHeader();
      return ok;
    });
  }
  function conflictDialog(id, fields, conflict) {
    var rows = Object.keys(conflict).map(function (k) { return '<tr><td>' + h(FL[k] || k) + '</td><td>' + h(fields[k].new) + '</td><td>' + h(conflict[k]) + '</td></tr>'; }).join('');
    modal('Alteração simultânea', '<p>Outra pessoa alterou este produto enquanto você editava.</p><table class="t"><tr><th>Campo</th><th>Seu valor</th><th>Valor atual</th></tr>' + rows + '</table>',
      [['Usar o valor atual', function () { closeModal(); if (V.open === id) openProduct(id, true); }], ['Manter o meu', function () {
        closeModal(); var f = {}; Object.keys(fields).forEach(function (k) { f[k] = { old: String(conflict[k] != null ? conflict[k] : fields[k].old), new: fields[k].new }; });
        pending[id] = f; flush(true).then(function () { if (V.open === id) openProduct(id, true); });
      }, 'save']]);
  }
  window.addEventListener('beforeunload', function (e) { if (Object.keys(pending).length) { flush(); e.preventDefault(); e.returnValue = ''; } });
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') flush(); });

  // ------------------------------------------------------------------ list filtering
  function listProducts() {
    var q = V.q.trim().toLowerCase();
    var out = Object.keys(P).map(function (k) { return P[k]; }).filter(function (p) {
      if (!active(p)) return false;
      var c = V.cat;
      if (c === 'marca') { if (brandSure(p) || discarded(p)) return false; }
      else if (c === 'selecionados') { if (p.d.status !== 'selecionado') return false; }
      else if (c === 'rejeitados') { if (!discarded(p)) return false; }
      else if (c !== 'todos' && catOf(p) !== c) return false;
      if (c !== 'rejeitados' && V.sit !== 'descartados' && discarded(p) && c !== 'todos') return false;
      if (V.brand && (V.brand === '-' ? p.d.brand : p.d.brand !== V.brand)) return false;
      if (V.sit && !sit(p, V.sit)) return false;
      if (V.day && pubOf(p).slice(0, 10) !== V.day) return false;
      if (q && (p.id + ' ' + title(p) + ' ' + p.d.brand + ' ' + p.d.model + ' ' + p.d.colour + ' ' + p.d.notes).toLowerCase().indexOf(q) < 0) return false;
      return true;
    });
    var rank = { 'Bolsas': 0, 'Óculos': 1, 'Mochilas': 5, 'Sapatos': 2, 'Jaquetas': 3, 'Roupas': 4, 'Outros acessórios': 6 };
    var pr = { 'Alta prioridade': 0, 'Média prioridade': 1, '': 2, 'Baixa prioridade': 3, 'Não quero cadastrar': 4 };
    out.sort(function (a, b) {
      if (V.sort === 'antigos') return pubOf(a) < pubOf(b) ? -1 : 1;
      if (V.sort === 'fotos') return b.d.photos.length - a.d.photos.length;
      if (V.sort === 'prioridade') return (pr[a.d.priority] - pr[b.d.priority]) || (rank[catOf(a)] - rank[catOf(b)]);
      if (V.sort === 'categoria') return (rank[catOf(a)] - rank[catOf(b)]) || (pubOf(a) < pubOf(b) ? 1 : -1);
      return pubOf(a) < pubOf(b) ? 1 : -1;
    });
    return out;
  }
  function counts() {
    var c = { fotos: Object.keys(PH).length, sel: 0, rev: 0, fix: 0, rej: 0, cats: {}, req: {} };
    Object.keys(P).forEach(function (k) {
      var p = P[k]; if (!active(p)) return;
      if (p.d.status === 'selecionado') c.sel++;
      if (p.d.reviewed) c.rev++;
      if (p.d.status === 'corrigir') c.fix++;
      if (discarded(p)) c.rej++;
      if (!discarded(p)) c.cats[catOf(p)] = (c.cats[catOf(p)] || 0) + 1;
      c.cats.todos = (c.cats.todos || 0) + (discarded(p) ? 0 : 1);
      if (!discarded(p) && !brandSure(p)) c.cats.marca = (c.cats.marca || 0) + 1;
      if (catOf(p) === 'Bolsas' && REQ.indexOf(p.d.brand) >= 0) {
        var r = c.req[p.d.brand] = c.req[p.d.brand] || { all: 0, sel: 0 };
        if (!discarded(p)) r.all++; if (p.d.status === 'selecionado') r.sel++;
      }
    });
    c.cats.selecionados = c.sel; c.cats.rejeitados = c.rej;
    return c;
  }

  // ------------------------------------------------------------------ main render
  function render() {
    var app = $('#app'); var c = counts();
    var scroll = window.scrollY;
    var html = '<header class="top"><h1>Grifes de Luxo<small>Central de Seleção de Produtos' + (S.role === 'admin' ? ' · administrador' : '') + '</small></h1>' +
      '<span class="save" id="saveState">' + h(saveState) + '</span>' +
      (S.undo ? '<button class="ibtn" data-a="undo">Desfazer</button>' : '') + '<button class="ibtn" data-a="logout">Sair</button></header><main class="wrap">';
    html += '<section class="prog"><div><b>' + c.fotos + '</b><span>Total de fotos disponíveis</span></div><div><b>' + c.sel + '</b><span>Produtos selecionados</span></div>' +
      '<div><b>' + c.rev + '</b><span>Produtos revisados</span></div><div><b>' + c.fix + '</b><span>Produtos a corrigir</span></div><div><b>' + c.rej + '</b><span>Produtos descartados</span></div></section>';
    if (S.role === 'admin') {
      html += '<nav class="modes" style="grid-template-columns:1fr 1fr 1fr"><button data-a="tab" data-v="admin" class="' + (V.tab === 'admin' ? 'on' : '') + '">Revisão</button>' +
        '<button data-a="tab" data-v="produtos" class="' + (V.tab === 'produtos' ? 'on' : '') + '">Produtos</button><button data-a="tab" data-v="fotos" class="' + (V.tab === 'fotos' ? 'on' : '') + '">Todas as fotos</button></nav>';
    } else {
      if (S.last_product && P[S.last_product] && V.tab === 'produtos' && !V.open) html += '<div class="resume"><span>Continuar de onde parou: <b>' + h(title(P[S.last_product])) + '</b></span><button data-a="open" data-id="' + h(S.last_product) + '">Continuar</button></div>';
      html += '<nav class="modes"><button data-a="tab" data-v="produtos" class="' + (V.tab === 'produtos' ? 'on' : '') + '">Produtos agrupados</button><button data-a="tab" data-v="fotos" class="' + (V.tab === 'fotos' ? 'on' : '') + '">Todas as fotos</button></nav>';
    }
    if (V.tab === 'admin') html += renderAdmin(c);
    else if (V.tab === 'fotos') html += renderPhotos();
    else html += renderProducts(c);
    html += '</main>';
    app.innerHTML = html;
    if (V.tab === 'admin' && V.atab === 'alteracoes') loadChanges();
    window.scrollTo(0, scroll);
  }

  function renderProducts(c) {
    var html = '';
    if (V.cat === 'todos' || V.cat === 'Bolsas') {
      html += '<section class="req"><h2>Coleção de bolsas solicitada · meta 10 por marca</h2><div class="g">' + REQ.map(function (b) {
        var r = c.req[b] || { all: 0, sel: 0 };
        return '<button data-a="reqbrand" data-v="' + h(b) + '"><b>' + r.sel + '/10</b><span>' + h(b) + '</span><span>' + r.all + ' disponíveis</span><div class="bar"><i style="width:' + Math.min(100, r.sel * 10) + '%"></i></div></button>';
      }).join('') + '</div></section>';
    }
    html += '<nav class="cats">' + NAV.map(function (n) {
      return '<button data-a="cat" data-v="' + h(n[0]) + '" class="' + (V.cat === n[0] ? 'on ' : '') + (n[2] ? 'hi' : '') + '">' + h(n[1]) + '<small>' + (c.cats[n[0]] || 0) + '</small></button>';
    }).join('') + '</nav>';
    var brands = {}; Object.keys(P).forEach(function (k) { if (active(P[k]) && P[k].d.brand) brands[P[k].d.brand] = 1; });
    var days = {}; Object.keys(PH).forEach(function (k) { if (PH[k].pub) days[PH[k].pub.slice(0, 10)] = 1; });
    html += '<div class="filters"><select data-f="brand"><option value="">Todas as marcas</option><option value="-"' + (V.brand === '-' ? ' selected' : '') + '>Sem marca informada</option>' +
      Object.keys(brands).sort().map(function (b) { return '<option' + (V.brand === b ? ' selected' : '') + '>' + h(b) + '</option>'; }).join('') + '</select>' +
      '<select data-f="sit">' + SIT.map(function (s) { return '<option value="' + s[0] + '"' + (V.sit === s[0] ? ' selected' : '') + '>' + s[1] + '</option>'; }).join('') + '</select>' +
      '<select data-f="day"><option value="">Todas as datas</option>' + Object.keys(days).sort().reverse().map(function (d) { return '<option value="' + d + '"' + (V.day === d ? ' selected' : '') + '>Publicado em ' + fmtDay(d) + '</option>'; }).join('') + '</select>' +
      '<select data-f="sort">' + [['recentes', 'Mais recentes'], ['antigos', 'Mais antigos'], ['categoria', 'Bolsas e óculos primeiro'], ['prioridade', 'Por prioridade'], ['fotos', 'Mais fotos']].map(function (s) { return '<option value="' + s[0] + '"' + (V.sort === s[0] ? ' selected' : '') + '>' + s[1] + '</option>'; }).join('') + '</select>' +
      '<input data-f="q" type="search" placeholder="Buscar por nome, marca, código…" value="' + h(V.q) + '"></div>';
    var list = listProducts();
    html += '<p class="count">' + list.length + ' produto' + (list.length === 1 ? '' : 's') + '</p><div class="grid">' + list.slice(0, V.limit).map(card).join('') + '</div>';
    if (list.length > V.limit) html += '<button class="more" data-a="more">Mostrar mais (' + (list.length - V.limit) + ')</button>';
    if (!list.length) html += '<p class="note">Nenhum produto com estes filtros.</p>';
    return html;
  }
  function card(p) {
    var f = p.d.photos[0]; var fl = flags(p).filter(function (x) { return x[0] === 'brand' || x[0] === 'photos'; });
    var b = p.d.brand || (p.ai.brand ? p.ai.brand + '?' : 'Marca a confirmar');
    return '<button class="card' + (discarded(p) ? ' rej' : '') + '" data-a="open" data-id="' + h(p.id) + '"><div class="im">' + (f ? '<img decoding="async" alt="" data-src="' + thumb(f) + '">' : '') +
      (p.d.status !== 'pendente' ? '<span class="st ' + p.d.status + '">' + STL[p.d.status] + '</span>' : '') + '<span class="n">' + p.d.photos.length + ' foto' + (p.d.photos.length === 1 ? '' : 's') + '</span></div>' +
      '<div class="tx"><b>' + h(title(p)) + '</b><small>' + h(catOf(p)) + ' · ' + h(b) + '</small><small>' + h(p.id) + ' · ' + fmtDay(pubOf(p)) + '</small>' +
      '<div class="chips">' + fl.map(function (x) { return '<span class="chip">' + x[1] + '</span>'; }).join('') + (p.d.priority && p.d.priority !== 'Não quero cadastrar' ? '<span class="chip ok">' + h(p.d.priority) + '</span>' : '') + '</div></div></button>';
  }

  function photoList() {
    return Object.keys(PH).map(function (k) { return PH[k]; }).filter(function (x) {
      var o = OWN[x.id]; var c = o ? catOf(P[o]) : x.cat;
      if (V.pcat === 'sem') return !o;
      if (V.pcat === 'enviadas') return x.src === 'upload';
      if (V.pcat && c !== V.pcat) return false;
      if (V.day && (x.pub || '').slice(0, 10) !== V.day) return false;
      return true;
    }).sort(function (a, b) { return (a.pub || '') < (b.pub || '') ? (V.sort === 'antigos' ? -1 : 1) : (V.sort === 'antigos' ? 1 : -1); });
  }
  function renderPhotos() {
    var cats = [['', 'Todas'], ['Bolsas', 'Bolsas'], ['Óculos', 'Óculos'], ['Sapatos', 'Sapatos'], ['Mochilas', 'Mochilas'], ['Jaquetas', 'Jaquetas'], ['Roupas', 'Roupas'], ['Outros acessórios', 'Outros acessórios'], ['sem', 'Fotos sem produto'], ['enviadas', 'Fotos enviadas']];
    var list = photoList();
    var html = '<nav class="cats">' + cats.map(function (c) { return '<button data-a="pcat" data-v="' + h(c[0]) + '" class="' + (V.pcat === c[0] ? 'on' : '') + '">' + c[1] + '</button>'; }).join('') + '</nav>';
    html += '<div class="filters"><select data-f="sort"><option value="recentes">Mais recentes</option><option value="antigos"' + (V.sort === 'antigos' ? ' selected' : '') + '>Mais antigas</option></select>' +
      '<button class="btn" data-a="uploadfree">Enviar fotos do celular</button></div>';
    html += '<p class="count">' + list.length + ' foto' + (list.length === 1 ? '' : 's') + ' · toque para ampliar</p><div class="pgrid">' + list.slice(0, V.plimit).map(function (x) {
      var o = OWN[x.id];
      return '<button class="ph" data-a="viewall" data-f="' + h(x.id) + '"><img decoding="async" alt="" data-src="' + thumb(x.id) + '">' + (o ? '' : '<span class="free">sem produto</span>') +
        '<span class="lab">' + (o ? h(o) : (x.src === 'upload' ? 'Enviada' : '')) + ' · ' + fmtDay(x.pub) + '</span></button>';
    }).join('') + '</div>';
    if (list.length > V.plimit) html += '<button class="more" data-a="pmore">Mostrar mais (' + (list.length - V.plimit) + ')</button>';
    return html;
  }

  // ------------------------------------------------------------------ product sheet
  function openProduct(id, keepScroll) {
    var p = P[id]; if (!p) { toast('Produto não encontrado (pode ter sido juntado a outro).', true); return; }
    if (p.d.status === 'mesclado' && p.d.merged_into && P[p.d.merged_into]) { toast(id + ' foi juntado a ' + p.d.merged_into); id = p.d.merged_into; p = P[id]; }
    if (V.open !== id) { V.sel = null; if (location.hash !== '#p/' + id) history.pushState({ p: id }, '', '#p/' + id); }
    V.open = id; S.last_product = id;
    var old = $('.sheet'); var st = keepScroll && old ? old.scrollTop : 0;
    if (old) old.remove();
    var el = document.createElement('div'); el.className = 'sheet'; el.innerHTML = sheetHtml(p);
    document.body.appendChild(el); document.body.style.overflow = 'hidden'; el.scrollTop = st;
    bindGallery(el);
    api('/api/history?product=' + encodeURIComponent(id)).then(function (j) { var hEl = $('#hist', el); if (hEl && j.history) hEl.innerHTML = histHtml(j.history); });
  }
  function closeProduct() {
    flush(); var el = $('.sheet'); if (el) el.remove(); document.body.style.overflow = ''; V.open = null; V.sel = null; var sb = $('.selbar'); if (sb) sb.remove(); render();
  }
  function refreshOpenHeader() {
    if (!V.open || !P[V.open]) return; var p = P[V.open];
    $$('.f[data-k]').forEach(function (f) { var k = f.getAttribute('data-k'); f.classList.toggle('dirty', !!(pending[V.open] && pending[V.open][k])); });
    var u = $('#uncert'); if (u) u.innerHTML = uncertHtml(p);
  }
  function uncertHtml(p) {
    var f = flags(p);
    if (!f.length) return '<span class="chip ok">Informações confirmadas</span>';
    return f.map(function (x) { return '<span class="chip">' + x[1] + '<button data-a="confirm" data-k="' + x[0] + '">Está correto</button></span>'; }).join('');
  }
  function neighbours(id) { var l = listProducts().map(function (p) { return p.id; }); var i = l.indexOf(id); return [i > 0 ? l[i - 1] : '', i >= 0 && i < l.length - 1 ? l[i + 1] : '']; }
  function field(p, k, label, type, extra) {
    var v = p.d[k] || ''; var dirty = pending[p.id] && pending[p.id][k];
    var inp;
    if (type === 'textarea') inp = '<textarea data-k="' + k + '" rows="4">' + h(v) + '</textarea>';
    else if (type === 'select') inp = '<select data-k="' + k + '">' + extra.map(function (o) { return '<option value="' + h(o) + '"' + (o === v ? ' selected' : '') + '>' + h(o || '—') + '</option>'; }).join('') + '</select>';
    else inp = '<input data-k="' + k + '" value="' + h(v) + '"' + (type === 'num' ? ' inputmode="decimal"' : '') + (type === 'price' ? ' inputmode="decimal" placeholder="R$"' : '') + (extra && extra.list ? ' list="' + extra.list + '"' : '') + ' autocomplete="off">';
    return '<label class="f' + (dirty ? ' dirty' : '') + '" data-k="' + k + '"><span>' + label + '</span>' + inp + (extra && extra.sug ? extra.sug : '') + '</label>';
  }
  function sheetHtml(p) {
    var nb = neighbours(p.id), d = p.d, ai = p.ai || {};
    var gal = d.photos.length ? '<div class="gal" id="gal">' + d.photos.map(function (f, i) {
      return '<figure style="background-image:url(\'' + thumb(f) + '\')"><img decoding="async" alt="Foto ' + (i + 1) + '" data-src="' + orig(f) + '" data-a="viewer" data-i="' + i + '">' +
        '<figcaption>' + (i < 4 ? POS[i] : 'Foto extra') + ' · ' + (i + 1) + '/' + d.photos.length + '</figcaption><button class="zoom" data-a="viewer" data-i="' + i + '">Ampliar</button></figure>';
    }).join('') + '</div><div class="dots" id="dots">' + d.photos.map(function (f, i) { return '<i class="' + (i ? '' : 'on') + '"></i>'; }).join('') + '</div>' : '<div class="galempty">Este produto está sem fotos. Adicione fotos da coleção ou envie do celular.</div>';
    var slots = POS.map(function (n, i) { var f = d.photos[i]; return f ? '<button class="slot" data-a="viewer" data-i="' + i + '" style="background-image:url(\'' + thumb(f) + '\')"><span>' + n + '</span></button>' : '<div class="slot miss"><span>' + n + '<br>falta foto</span></div>'; }).join('');
    var brandSug = '';
    if (ai.brand && ai.brand !== d.brand) brandSug = '<div class="sug">Sugestão (' + h(ai.brand_basis === 'lida na foto' ? 'marca lida na foto' : 'palpite da IA, a confirmar') + '): <button data-a="use" data-k="brand" data-v="' + h(ai.brand) + '">' + h(ai.brand) + '</button></div>';
    else if (ai.brand && ai.brand_basis) brandSug = '<div class="sug">' + (ai.brand_basis === 'lida na foto' ? 'Marca lida na própria foto.' : 'Marca proposta pela IA — a confirmar.') + '</div>';
    var models = [ai.model].concat(ai.model_alternatives || []).filter(function (m) { return m && m !== d.model; });
    var modelSug = models.length ? '<div class="sug">Sugestões da IA (a confirmar): ' + models.map(function (m) { return '<button data-a="use" data-k="model" data-v="' + h(m) + '">' + h(m) + '</button>'; }).join('') + '</div>' : '';
    var colSug = ai.colour && ai.colour !== d.colour ? '<div class="sug">Sugestão da IA: <button data-a="use" data-k="colour" data-v="' + h(ai.colour) + '">' + h(ai.colour) + '</button></div>' : '';
    var sizes = (ai.sizes || []).map(function (o, i) {
      var dims = Object.keys(o.dims_cm || {}).map(function (k) { return k.replace('_', ' ') + ' ' + o.dims_cm[k]; }).join(' · ');
      return '<div class="ref"><b>' + h(o.size) + '</b>: ' + (dims ? h(dims) + ' cm' : 'medidas não publicadas') + (o.conflict || !dims ?' <span class="chip">fontes divergentes: ' + h(o.conflict) + '</span>' : ' <button class="btn" data-a="usesize" data-i="' + i + '">Usar estas medidas</button>') +
        '<br><small>' + o.sources.map(function (s) { return '<a href="' + h(s.url) + '" target="_blank" rel="noopener noreferrer">' + h(s.site) + '</a> (' + h(s.value) + ')'; }).join(' · ') + '</small></div>';
    }).join('');
    var sel = V.sel;
    var managed = d.photos.map(function (f, i) {
      var note = (d.photo_notes || {})[f];
      return '<button class="ph' + (sel && sel[f] ? ' sel' : '') + '" data-a="' + (sel ? 'pick' : 'pmenu') + '" data-f="' + h(f) + '" data-i="' + i + '"><img alt="" data-src="' + thumb(f) + '">' + (sel ? '<span class="tick">' + (sel[f] ? '✓' : '') + '</span>' : '') +
        '<span class="lab">' + (i === 0 ? '★ Principal' : (i < 4 ? POS[i] : 'Extra ' + (i + 1))) + (note ? ' · obs.' : '') + '</span></button>';
    }).join('');
    var stBtn = function (s, cls, label) { return '<button class="big ' + cls + (d.status === s ? ' on' : '') + '" data-a="status" data-v="' + (d.status === s ? 'pendente' : s) + '">' + (d.status === s ? '✓ ' : '') + label + '</button>'; };
    var cmp = '';
    if (S.role === 'admin') {
      cmp = '<details class="sec"><summary>Antes (IA) e agora</summary><div><table class="t"><tr><th>Campo</th><th>IA / original</th><th>Agora</th></tr>' +
        ['name', 'brand', 'model', 'category', 'colour', 'material', 'description', 'priority'].map(function (k) { var a = ai[k] || (k === 'category' ? ai.category : ''); var n = d[k] || ''; return '<tr class="' + (String(a || '') !== String(n) ? 'chg' : '') + '"><td>' + FL[k] + '</td><td>' + h(a) + '</td><td>' + h(n) + '</td></tr>'; }).join('') +
        '<tr class="' + (JSON.stringify(ai.photos || []) !== JSON.stringify(d.photos) ? 'chg' : '') + '"><td>Fotos</td><td>' + (ai.photos || []).length + '</td><td>' + d.photos.length + '</td></tr></table>' +
        '<p class="note">Origem: ' + h(p.origin) + ' · versão ' + p.v + ' · atualizado ' + fmtTs(p.updated_at) + ' por ' + h(p.updated_by || '') + '</p></div></details>';
    }
    return '<div class="hd"><button class="nav" data-a="close">←</button><div class="t">' + h(title(p)) + '<small>' + h(p.id) + ' · ' + h(catOf(p)) + (d.dup_of ? ' · possível duplicado de ' + h(d.dup_of) : '') + '</small></div>' +
      '<button class="nav" data-a="open" data-id="' + h(nb[0]) + '"' + (nb[0] ? '' : ' disabled') + '>‹</button><button class="nav" data-a="open" data-id="' + h(nb[1]) + '"' + (nb[1] ? '' : ' disabled') + '>›</button></div>' +
      '<div class="lay"><div>' + gal + '</div><div class="body">' +
      '<div class="slots">' + slots + '</div>' +
      '<div class="acts">' + stBtn('selecionado', 'yes', 'Quero este produto') + stBtn('corrigir', 'fix', 'Precisa de correção') + stBtn('rejeitado', 'no', 'Não quero este produto') + '</div>' +
      '<div class="uncert" id="uncert">' + uncertHtml(p) + '</div>' +
      '<details class="sec" open><summary>Informações do produto</summary><div>' +
      field(p, 'name', 'Nome do produto') + field(p, 'brand', 'Marca', 'text', { list: 'brands', sug: brandSug }) + field(p, 'model', 'Modelo', 'text', { sug: modelSug }) +
      field(p, 'category', 'Categoria', 'select', [''].concat(S.cats)) + field(p, 'colour', 'Cor', 'text', { sug: colSug }) + field(p, 'size', 'Tamanho (ex.: PM, MM, pequeno)') + field(p, 'material', 'Material') +
      '</div></details>' +
      '<details class="sec"' + (sizes ? ' open' : '') + '><summary>Medidas</summary><div><div class="row3">' + field(p, 'width', 'Largura (cm)', 'num') + field(p, 'height', 'Altura (cm)', 'num') + field(p, 'depth', 'Profundidade (cm)', 'num') + '</div>' +
      (sizes ? '<p class="note">Medidas publicadas para o modelo sugerido (confira o tamanho da peça antes de usar):</p>' + sizes : '<p class="note">Sem medidas pesquisadas para este produto. Preencha se souber.</p>') + '</div></details>' +
      '<details class="sec" open><summary>Venda</summary><div>' + field(p, 'supplier', 'Fornecedor') + field(p, 'availability', 'Disponibilidade', 'select', AVAIL.indexOf(d.availability) < 0 ? AVAIL.concat([d.availability]) : AVAIL) + field(p, 'price', 'Preço de venda (R$)', 'price') +
      '<div class="f"><span>Prioridade de venda</span><div class="prio">' + S.prios.slice(1).map(function (o) { return '<button data-a="prio" data-v="' + h(o) + '" class="' + (d.priority === o ? 'on' : '') + '">' + h(o) + '</button>'; }).join('') + '</div></div></div></details>' +
      '<details class="sec"><summary>Descrição e observações</summary><div>' + field(p, 'description', 'Descrição', 'textarea') + field(p, 'notes', 'Observações para a equipe', 'textarea') + '</div></details>' +
      '<details class="sec" open><summary>Fotos (' + d.photos.length + ')</summary><div><p class="note">Toque numa foto para escolher a principal, mudar a ordem, remover ou mover. As 4 primeiras formam a galeria: Frente, Verso ou lateral, Interior, Detalhes.</p>' +
      '<div class="pgrid">' + managed + '</div><div class="tools">' +
      (sel ? '<button class="btn dark" data-a="selend">Concluir seleção</button>' : '<button class="btn" data-a="selstart">Selecionar várias fotos</button>') +
      '<button class="btn" data-a="addphotos">+ Adicionar da coleção</button><button class="btn" data-a="upload">Enviar fotos do celular</button>' +
      (conf(p, 'photos') ? '' : '<button class="btn" data-a="confirm" data-k="photos">Fotos conferidas</button>') + '</div></div></details>' +
      '<details class="sec"><summary>Duplicados e grupos</summary><div><div class="tools"><button class="btn" data-a="merge">Juntar produtos</button><button class="btn" data-a="dup">' + (d.dup_of ? 'Duplicado de ' + h(d.dup_of) + ' (alterar)' : 'Marcar como duplicado') + '</button></div>' +
      '<p class="note">Juntar: as fotos do outro produto passam para este (nada é apagado; pode desfazer). Para separar fotos, use "Selecionar várias fotos".</p>' +
      ((d.merged_from || []).length ? '<p class="note">Já juntou: ' + d.merged_from.map(h).join(', ') + '</p>' : '') + (d.split_from ? '<p class="note">Separado de: ' + h(d.split_from) + '</p>' : '') + '</div></details>' +
      '<details class="sec"><summary>Sugestões da IA e pesquisa</summary><div><p class="note">Sugestões automáticas — não são informações confirmadas.</p>' +
      '<p class="ref">Marca sugerida: <b>' + h(ai.brand || '—') + '</b>' + (ai.brand_basis ? ' (' + h(ai.brand_basis) + ')' : '') + '</p>' +
      '<p class="ref">Modelo sugerido: <b>' + h(ai.model || '—') + '</b>' + ((ai.model_alternatives || []).length ? ' · outras possibilidades: ' + ai.model_alternatives.map(h).join(', ') : '') + '</p>' +
      '<p class="ref">Cor sugerida: ' + h(ai.colour || '—') + (ai.material ? ' · material: ' + h(ai.material) : '') + '</p>' +
      ((ai.references || []).length ? '<p class="ref">Referências: ' + ai.references.map(function (r) { return '<a href="' + h(r.url) + '" target="_blank" rel="noopener noreferrer">' + h(r.label) + '</a>'; }).join(' · ') + '</p>' : '') +
      (ai.research_note ? '<p class="note">' + h(ai.research_note) + '</p>' : '') + '<p class="note">Origem: ' + h(p.origin) + '</p></div></details>' + cmp +
      '<details class="sec"><summary>Histórico de alterações</summary><div id="hist"><p class="note">Carregando…</p></div></details>' +
      '<datalist id="brands">' + ['Gucci', 'Louis Vuitton', 'Prada', 'Hermès', 'Chanel', 'Dior', 'Fendi', 'Celine', 'Saint Laurent', 'Balenciaga', 'Bottega Veneta', 'Loewe', 'Miu Miu', 'Valentino', 'Goyard', 'Burberry', 'Moncler', 'Tiffany & Co.', 'Versace', 'Givenchy'].map(function (b) { return '<option value="' + h(b) + '">'; }).join('') + '</datalist>' +
      '</div></div>' +
      (sel ? '' : '<div class="foot"><span class="msg" id="footMsg">' + h(saveState) + '</span><button class="big save" data-a="savenow">Salvar alterações</button></div>');
  }
  function histHtml(list) {
    if (!list.length) return '<p class="note">Nenhuma alteração ainda.</p>';
    var seen = {};
    return '<ul class="hist">' + list.map(function (c) {
      var v = function (x) { if (c.field === 'photos' || c.field === 'merged_from' || c.field === 'photos_before_merge') { try { return JSON.parse(x || '[]').length + ' foto(s)'; } catch (e) { return x; } } return x === '' ? '—' : x; };
      var undo = !seen[c.batch] && !c.undone_by && !c.undo_of && (S.role === 'admin' || c.user === 'Você') ? ' <button class="btn" data-a="undoB" data-b="' + c.batch + '">Desfazer</button>' : '';
      seen[c.batch] = 1;
      return '<li><b>' + h(FL[c.field] || c.field) + '</b>: ' + h(v(c.old)) + ' → ' + h(v(c.new)) + ' <span class="note">(' + h(c.user) + ', ' + fmtTs(c.ts) + (c.undone_by ? ', desfeito' : '') + ')</span>' + undo + '</li>';
    }).join('') + '</ul>';
  }
  function bindGallery(el) {
    var g = $('#gal', el), dots = $$('#dots i', el); if (!g) return;
    var imgs = $$('img', g);
    var ahead = function (i) { [i, i + 1].forEach(function (k) { if (imgs[k] && imgs[k].getAttribute('data-src')) IQ.unshift(imgs[k]); }); pumpImgs(); };   // current + next photo first
    ahead(0);
    g.addEventListener('scroll', function () { var i = Math.round(g.scrollLeft / g.clientWidth); dots.forEach(function (d, k) { d.classList.toggle('on', k === i); }); ahead(i); }, { passive: true });
  }

  // ------------------------------------------------------------------ fullscreen viewer
  function viewer(files, start, opts) {
    opts = opts || {};
    var el = document.createElement('div'); el.className = 'viewer';
    el.innerHTML = '<div class="vt"><span id="vcap"></span><button data-v="zoom">Ampliar +</button><button data-v="close">Fechar ✕</button></div><div class="vs">' +
      files.map(function (f) { return '<div class="vf"><img alt="" data-src="' + orig(f) + '"></div>'; }).join('') + '</div><div class="vb" id="vbar"></div>';
    document.body.appendChild(el);
    var vs = $('.vs', el), cur = start || 0, zoom = 1;
    function cap() {
      cur = Math.round(vs.scrollLeft / vs.clientWidth); var f = files[cur]; var o = OWN[f];
      [cur, cur + 1].forEach(function (k) { var im = vs.children[k] && vs.children[k].querySelector('img'); if (im && im.getAttribute('data-src')) IQ.unshift(im); }); pumpImgs();
      $('#vcap', el).textContent = (cur + 1) + ' / ' + files.length + (o ? ' · ' + o : ' · sem produto') + (PH[f] && PH[f].pub ? ' · ' + fmtDay(PH[f].pub) : '');
      $('#vbar', el).innerHTML = opts.bar ? opts.bar(f) : '';
    }
    function setZoom(z) {
      var fr = vs.children[cur], im = fr.querySelector('img'); zoom = z;
      fr.classList.toggle('z', z > 1); vs.style.overflowX = z > 1 ? 'hidden' : 'auto';
      im.style.width = z > 1 ? (fr.clientWidth * z) + 'px' : ''; $('[data-v=zoom]', el).textContent = z > 1 ? (z >= 4 ? 'Reduzir' : 'Ampliar +') : 'Ampliar +';
      if (z > 1) { fr.scrollLeft = (fr.scrollWidth - fr.clientWidth) / 2; fr.scrollTop = (fr.scrollHeight - fr.clientHeight) / 2; }
    }
    requestAnimationFrame(function () { vs.scrollLeft = cur * vs.clientWidth; cap(); });
    vs.addEventListener('scroll', function () { if (zoom === 1) cap(); }, { passive: true });
    el.addEventListener('click', function (e) {
      var b = e.target.closest('[data-v]');
      if (b && b.getAttribute('data-v') === 'close') { el.remove(); return; }
      if (b && b.getAttribute('data-v') === 'zoom') { setZoom(zoom === 1 ? 2.2 : (zoom < 4 ? 4 : 1)); return; }
      if (e.target.tagName === 'IMG' && e.detail === 2) setZoom(zoom === 1 ? 2.2 : 1);
      var a = e.target.closest('[data-va]'); if (a && opts.onAct) { opts.onAct(a.getAttribute('data-va'), files[cur], el); }
    });
    return el;
  }

  // ------------------------------------------------------------------ modals / pickers
  function modal(titleTxt, body, buttons) {
    closeModal();
    var el = document.createElement('div'); el.className = 'modal'; el.id = 'modal';
    el.innerHTML = '<div class="box"><div class="mh"><b>' + h(titleTxt) + '</b><button class="btn" data-m="x">Fechar</button></div><div class="mb">' + body + '</div>' +
      (buttons && buttons.length ? '<div class="mf">' + buttons.map(function (b, i) { return '<button class="big ' + (b[2] || '') + '" data-m="' + i + '">' + h(b[0]) + '</button>'; }).join('') + '</div>' : '') + '</div>';
    document.body.appendChild(el);
    el.addEventListener('click', function (e) {
      if (e.target === el) return closeModal();
      var b = e.target.closest('[data-m]'); if (!b) return;
      var k = b.getAttribute('data-m'); if (k === 'x') return closeModal();
      buttons[+k][1]();
    });
    return el;
  }
  function closeModal() { var m = $('#modal'); if (m) m.remove(); }
  function productPicker(titleTxt, exclude, suggestFrom, onPick, allowNew) {
    var sugg = {};
    (suggestFrom || []).forEach(function (f) { ((PH[f] || {}).sim || []).forEach(function (s, i) { var o = OWN[s]; if (o && o !== exclude) sugg[o] = (sugg[o] || 0) + (12 - i); }); });
    var sIds = Object.keys(sugg).sort(function (a, b) { return sugg[b] - sugg[a]; }).slice(0, 8);
    var item = function (p) { var f = p.d.photos[0]; return '<button data-pick="' + h(p.id) + '">' + (f ? '<img alt="" data-src="' + thumb(f) + '">' : '<img alt="">') + '<span><b>' + h(title(p)) + '</b><small>' + h(p.id) + ' · ' + h(catOf(p)) + ' · ' + p.d.photos.length + ' fotos</small></span></button>'; };
    var m = modal(titleTxt, '<input class="f" style="width:100%;padding:11px;border:1px solid #d9cdb1;border-radius:9px;margin-bottom:10px" type="search" id="pq" placeholder="Buscar produto por nome, marca ou código">' +
      (allowNew ? '<div class="plist"><button data-pick="__new"><img alt=""><span><b>+ Criar produto novo com estas fotos</b><small>Separar em um produto novo</small></span></button></div>' : '') +
      (sIds.length ? '<p class="note">Sugestões (fotos parecidas):</p><div class="plist">' + sIds.map(function (id) { return item(P[id]); }).join('') + '</div>' : '') +
      '<p class="note">Todos os produtos:</p><div class="plist" id="pall"></div>', []);
    var all = Object.keys(P).map(function (k) { return P[k]; }).filter(function (p) { return active(p) && p.id !== exclude; });
    var draw = function () {
      var q = ($('#pq', m).value || '').toLowerCase();
      var l = all.filter(function (p) { return !q || (p.id + ' ' + title(p) + ' ' + p.d.brand + ' ' + catOf(p)).toLowerCase().indexOf(q) >= 0; });
      $('#pall', m).innerHTML = l.slice(0, 40).map(item).join('') + (l.length > 40 ? '<p class="note">Digite para encontrar mais (' + l.length + ').</p>' : '');
    };
    draw(); $('#pq', m).addEventListener('input', draw);
    m.addEventListener('click', function (e) { var b = e.target.closest('[data-pick]'); if (b) { closeModal(); onPick(b.getAttribute('data-pick')); } });
  }
  function photoPicker(p) {
    var chosen = {}, mode = 'sug';
    var mine = {}; p.d.photos.forEach(function (f) { mine[f] = 1; });
    var sc = {}; p.d.photos.forEach(function (f) { ((PH[f] || {}).sim || []).forEach(function (s, i) { if (!mine[s]) sc[s] = (sc[s] || 0) + (12 - i); }); });
    var sug = Object.keys(sc).sort(function (a, b) { return sc[b] - sc[a]; }).slice(0, 36);
    var m = modal('Adicionar fotos da coleção', '<nav class="cats"><button data-t="sug" class="on">Sugeridas</button><button data-t="sem">Sem produto</button><button data-t="cat">Mesma categoria</button><button data-t="all">Todas</button></nav><div class="pgrid" id="pp"></div><p class="note" id="ppn"></p>',
      [['Adicionar fotos selecionadas', function () {
        var fs = Object.keys(chosen); if (!fs.length) return toast('Selecione pelo menos uma foto.', true);
        var moving = fs.filter(function (f) { return OWN[f] && OWN[f] !== p.id; });
        closeModal();
        act({ op: 'add_photos', id: p.id, photos: fs }, fs.length + ' foto(s) adicionada(s)' + (moving.length ? ' (' + moving.length + ' saiu de outro produto)' : '')).then(function () { openProduct(p.id, true); });
      }, 'save']]);
    var draw = function () {
      var l;
      if (mode === 'sug') l = sug;
      else l = Object.keys(PH).filter(function (f) { if (mine[f]) return false; var o = OWN[f]; if (mode === 'sem') return !o; if (mode === 'cat') return (o ? catOf(P[o]) : PH[f].cat) === catOf(p); return true; });
      $('#pp', m).innerHTML = l.slice(0, 150).map(function (f) { var o = OWN[f]; return '<button class="ph' + (chosen[f] ? ' sel' : '') + '" data-c="' + h(f) + '"><img alt="" data-src="' + thumb(f) + '"><span class="tick">' + (chosen[f] ? '✓' : '') + '</span><span class="lab">' + (o ? h(o) : 'sem produto') + '</span></button>'; }).join('');
      $('#ppn', m).textContent = (l.length > 150 ? 'Mostrando 150 de ' + l.length + '. ' : '') + (mode === 'sug' && !l.length ? 'Sem sugestões para este produto.' : '') + ' Fotos que estão em outro produto serão movidas para este.';
    };
    draw();
    m.addEventListener('click', function (e) {
      var t = e.target.closest('[data-t]'); if (t) { mode = t.getAttribute('data-t'); $$('[data-t]', m).forEach(function (b) { b.classList.toggle('on', b === t); }); draw(); return; }
      var c = e.target.closest('[data-c]'); if (c) { var f = c.getAttribute('data-c'); if (chosen[f]) delete chosen[f]; else chosen[f] = 1; c.classList.toggle('sel', !!chosen[f]); c.querySelector('.tick').textContent = chosen[f] ? '✓' : ''; return; }
      if (e.target.tagName === 'IMG' && e.detail === 2) viewer([e.target.closest('[data-c]').getAttribute('data-c')], 0);
    });
  }
  function photoMenu(p, f, i) {
    var n = p.d.photos.length;
    var opts = [['view', 'Ver em tela cheia'], i > 0 ? ['main', '★ Tornar foto principal'] : null, i > 0 ? ['left', '← Mover para antes'] : null, i < n - 1 ? ['right', 'Mover para depois →'] : null,
      ['other', 'Esta foto pertence a outro produto'], ['split', 'Separar em um produto novo'], ['note', 'Escrever observação sobre a foto'], ['remove', 'Remover deste produto']].filter(Boolean);
    var m = modal('Foto ' + (i + 1) + ' de ' + n, '<img alt="" data-src="' + thumb(f) + '" style="display:block;max-height:30vh;margin:0 auto 10px;border-radius:8px"><div class="menu">' + opts.map(function (o) { return '<button data-o="' + o[0] + '">' + o[1] + '</button>'; }).join('') + '</div>', []);
    m.addEventListener('click', function (e) {
      var b = e.target.closest('[data-o]'); if (!b) return; var o = b.getAttribute('data-o'); closeModal();
      var order = p.d.photos.slice();
      if (o === 'view') return viewer(p.d.photos, i);
      if (o === 'main' || o === 'left' || o === 'right') {
        order.splice(i, 1); order.splice(o === 'main' ? 0 : (o === 'left' ? i - 1 : i + 1), 0, f);
        return act({ op: 'reorder', id: p.id, photos: order }, o === 'main' ? 'Foto principal alterada' : 'Ordem alterada').then(function () { openProduct(p.id, true); });
      }
      if (o === 'other') return movePhotos(p, [f]);
      if (o === 'split') return act({ op: 'split', id: p.id, photos: [f] }, 'Produto novo criado').then(function () { openProduct(p.id, true); });
      if (o === 'remove') return confirmBox('Remover a foto deste produto? Ela continua na coleção em "Fotos sem produto".', function () { act({ op: 'remove_photos', id: p.id, photos: [f] }, 'Foto removida do produto').then(function () { openProduct(p.id, true); }); });
      if (o === 'note') {
        var cur = (p.d.photo_notes || {})[f] || '';
        var mm = modal('Observação sobre a foto', '<textarea id="pn" style="width:100%;min-height:110px;padding:10px;border:1px solid #d9cdb1;border-radius:9px">' + h(cur) + '</textarea>', [['Salvar', function () {
          var v = $('#pn', mm).value; closeModal(); act({ op: 'photo_note', id: p.id, photo: f, note: v }, 'Observação salva').then(function () { openProduct(p.id, true); });
        }, 'save']]);
      }
    });
  }
  function movePhotos(p, fs) {
    productPicker('Estas fotos pertencem a outro produto', p.id, fs, function (target) {
      if (target === '__new') return act({ op: 'split', id: p.id, photos: fs }, 'Produto novo criado').then(function () { openProduct(p.id, true); });
      act({ op: 'move_photos', id: p.id, target: target, photos: fs }, fs.length + ' foto(s) movida(s) para ' + target).then(function () { V.sel = null; openProduct(p.id, true); });
    }, true);
  }
  function confirmBox(msg, yes) { modal('Confirmar', '<p>' + h(msg) + '</p>', [['Cancelar', closeModal], ['Confirmar', function () { closeModal(); yes(); }, 'save']]); }
  function uploadDialog(productId) {
    var inp = document.createElement('input'); inp.type = 'file'; inp.multiple = true; inp.accept = 'image/jpeg,image/png,image/webp';
    inp.addEventListener('change', function () {
      var files = Array.prototype.slice.call(inp.files || []); if (!files.length) return;
      var bad = files.filter(function (f) { return !/^image\/(jpeg|png|webp)$/.test(f.type) || f.size > 15 * 1024 * 1024; });
      if (bad.length) toast(bad.length + ' arquivo(s) ignorado(s): use JPEG, PNG ou WebP até 15 MB.', true);
      files = files.filter(function (f) { return bad.indexOf(f) < 0; }); if (!files.length) return;
      var fd = new FormData(); files.forEach(function (f) { fd.append('fotos[]', f, f.name); }); if (productId) fd.append('product', productId);
      setSave('Enviando ' + files.length + ' foto(s)…'); toast('Enviando ' + files.length + ' foto(s)…');
      flush().then(function () { return api('/api/upload', fd, true); }).then(function (j) {
        if (j.error) { setSave('Erro no envio'); return toast(j.error, true); }
        return load().then(function () {
          setSave('Salvo ✓');
          var ok = j.files.filter(function (x) { return x.id; }), dup = j.files.filter(function (x) { return x.duplicate; }), err = j.files.filter(function (x) { return x.error && !x.duplicate; });
          var body = '<p>' + ok.length + ' foto(s) enviada(s)' + (productId && ok.length ? ' e adicionada(s) a ' + h(productId) : ' — estão em "Fotos sem produto"') + '.</p>' +
            dup.map(function (x) { return '<p class="note">' + h(x.name) + ': já existe na coleção' + (x.product ? ' (produto ' + h(x.product) + ')' : '') + '. Não foi duplicada.</p>'; }).join('') +
            err.map(function (x) { return '<p class="note">' + h(x.name) + ': ' + h(x.error) + '</p>'; }).join('') +
            (!productId ? ok.map(function (x) { return '<div class="plist"><button data-up="' + h(x.id) + '"><img alt="" data-src="' + thumb(x.id) + '"><span><b>Associar a um produto</b><small>' + (x.suggest.length ? 'Parecida com: ' + x.suggest.map(h).join(', ') : 'Sem produto parecido encontrado') + '</small></span></button></div>'; }).join('') : '');
          var m = modal('Envio de fotos', body, [['Fechar', function () { closeModal(); if (V.open) openProduct(V.open, true); else render(); }, 'save']]);
          m.addEventListener('click', function (e) {
            var b = e.target.closest('[data-up]'); if (!b) return; var f = b.getAttribute('data-up'); var sug = (ok.filter(function (x) { return x.id === f; })[0] || {}).suggest || [];
            closeModal(); PH[f].sim = sug.map(function (pid) { return (P[pid] || { d: { photos: [] } }).d.photos[0]; }).filter(Boolean);
            productPicker('Associar a foto a um produto', '', [f], function (t) { if (t === '__new') return act({ op: 'create', photos: [f] }, 'Produto novo criado'); act({ op: 'add_photos', id: t, photos: [f] }, 'Foto associada a ' + t); }, true);
          });
        });
      }).catch(function () { setSave('Erro no envio'); toast('Falha no envio. Verifique a conexão.', true); });
    });
    inp.click();
  }

  // ------------------------------------------------------------------ admin
  var CH = null;
  function loadChanges() { api('/api/admin/changes').then(function (j) { CH = j; var el = $('#achg'); if (el) el.innerHTML = changesHtml(); }); }
  function renderAdmin(c) {
    var uploads = Object.keys(PH).filter(function (k) { return PH[k].src === 'upload'; }).length;
    var questions = Object.keys(P).filter(function (k) { var p = P[k]; return active(p) && (p.d.notes || p.d.status === 'corrigir' || Object.keys(p.d.photo_notes || {}).length); }).length;
    var corrected = Object.keys(P).filter(function (k) { return active(P[k]) && clientEdited(P[k]); }).length;
    var html = '<div class="kpi"><div><b>' + c.sel + '</b>Selecionados</div><div><b>' + c.rej + '</b>Rejeitados</div><div><b>' + corrected + '</b>Corrigidos pela cliente</div><div><b>' + uploads + '</b>Fotos enviadas</div><div><b>' + questions + '</b>Perguntas / a corrigir</div><div><b>' + c.rev + '</b>Revisados</div></div>';
    html += '<nav class="cats">' + [['alteracoes', 'Alterações'], ['listas', 'Listas'], ['exportar', 'Exportar e backup']].map(function (t) { return '<button data-a="atab" data-v="' + t[0] + '" class="' + (V.atab === t[0] ? 'on' : '') + '">' + t[1] + '</button>'; }).join('') + '</nav>';
    if (V.atab === 'alteracoes') {
      html += '<div class="filters"><select data-f="afil"><option value="pendente">A revisar</option><option value="aceito"' + (V.afil === 'aceito' ? ' selected' : '') + '>Aceitas</option><option value="desfeito"' + (V.afil === 'desfeito' ? ' selected' : '') + '>Desfeitas</option><option value="todas"' + (V.afil === 'todas' ? ' selected' : '') + '>Todas</option></select>' +
        '<select data-f="awho"><option value="">Cliente e administrador</option><option value="cliente"' + (V.awho === 'cliente' ? ' selected' : '') + '>Só a cliente</option><option value="admin"' + (V.awho === 'admin' ? ' selected' : '') + '>Só o administrador</option></select>' +
        '<button class="btn" data-a="acceptall">Aceitar todas as visíveis</button></div><div id="achg"><p class="note">Carregando…</p></div>';
    } else if (V.atab === 'listas') {
      var lists = [['selecionados', 'Produtos selecionados pela cliente', function (p) { return p.d.status === 'selecionado'; }], ['rejeitados', 'Produtos rejeitados', discarded],
        ['corrigidos', 'Informações corrigidas', clientEdited], ['perguntas', 'Perguntas e correções pendentes', function (p) { return p.d.notes || p.d.status === 'corrigir' || Object.keys(p.d.photo_notes || {}).length; }],
        ['duplicados', 'Duplicados e grupos alterados', function (p) { return p.d.dup_of || (p.d.merged_from || []).length || p.d.split_from; }],
        ['precos', 'Com preço / fornecedor informado', function (p) { return p.d.price || p.d.supplier; }], ['enviadas', 'Com fotos enviadas pela cliente', function (p) { return p.d.photos.some(function (f) { return PH[f] && PH[f].src === 'upload'; }); }]];
      html += lists.map(function (l) {
        var ps = Object.keys(P).map(function (k) { return P[k]; }).filter(function (p) { return active(p) && l[2](p); });
        return '<details class="sec"' + (ps.length ? ' open' : '') + '><summary>' + l[1] + ' (' + ps.length + ')</summary><div><table class="t"><tr><th>Produto</th><th>Situação</th><th>Marca / modelo</th><th>Preço</th><th>Fornecedor</th><th>Prioridade</th><th>Obs.</th></tr>' +
          ps.map(function (p) { return '<tr><td><a href="#p/' + h(p.id) + '" data-a="open" data-id="' + h(p.id) + '">' + h(p.id) + '</a><br>' + h(title(p)) + '</td><td>' + STL[p.d.status] + '</td><td>' + h(p.d.brand) + ' ' + h(p.d.model) + '</td><td>' + h(p.d.price) + '</td><td>' + h(p.d.supplier) + '</td><td>' + h(p.d.priority) + '</td><td>' + h(p.d.notes) + '</td></tr>'; }).join('') + '</table></div></details>';
      }).join('');
    } else {
      var kinds = [['preliminar', 'Todas as classificações preliminares (IA + correções)'], ['selecionados', 'Produtos selecionados pela cliente'], ['corrigidos', 'Produtos corrigidos pela cliente'], ['rejeitados', 'Produtos rejeitados'],
        ['faltam-fotos', 'Faltam fotos (menos de 4)'], ['faltam-medidas', 'Faltam medidas'], ['falta-fornecedor', 'Falta fornecedor'], ['com-preco', 'Com preço informado'], ['agrupamento', 'Correções de agrupamento (juntar/separar/mover)']];
      html += '<section class="batch"><b>Exportações</b><p class="note">Arquivos gerados no servidor com os dados atuais.</p><div class="exp">' + kinds.map(function (k) { return '<span>' + k[1] + '</span><a class="btn" href="' + BASE + '/export/' + k[0] + '.json">JSON</a><a class="btn" href="' + BASE + '/export/' + k[0] + '.csv">CSV</a>'; }).join('') +
        '<span><b>Rascunho WooCommerce</b> (selecionados; não publica nada)</span><span></span><a class="btn gold" href="' + BASE + '/export/woocommerce-rascunho.csv">CSV</a></div>' +
        '<p class="note">A seleção da cliente indica interesse, não autorização de venda: autenticidade, direitos de imagem, disponibilidade, preço e publicação ainda precisam ser verificados.</p></section>' +
        '<section class="batch"><b>Backup do banco de dados</b><p class="note">Automático a cada hora com alterações (últimas 72 cópias).</p><button class="btn dark" data-a="backup">Fazer backup agora</button> <span id="bk" class="note"></span></section>';
    }
    return html;
  }
  function changesHtml() {
    if (!CH) return '';
    var l = CH.batches.filter(function (b) {
      if (V.awho && b.role !== V.awho) return false;
      if (V.afil === 'pendente') return !b.review && !b.undone_by && !b.undo_of;
      if (V.afil === 'aceito') return b.review === 'aceito';
      if (V.afil === 'desfeito') return b.undone_by || b.undo_of;
      return true;
    });
    if (!l.length) return '<p class="note">Nenhuma alteração nesta lista.</p>';
    var val = function (c, x) { if (/^\[/.test(x || '')) { try { var a = JSON.parse(x); return a.length + ' foto(s)'; } catch (e) { } } return x === '' || x == null ? '—' : x; };
    return l.slice(0, 300).map(function (b) {
      var prods = {}; b.changes.forEach(function (c) { prods[c.product_id] = 1; });
      return '<div class="batch' + (b.undone_by ? ' undone' : '') + '" data-batch="' + b.id + '"><div class="bh"><b>' + h(b.summary) + '</b><span class="tag ' + h(b.role) + '">' + h(b.role === 'cliente' ? 'Cliente (' + b.user + ')' : 'Administrador') + '</span><span class="note">' + fmtTs(b.ts) + '</span>' +
        (b.review ? '<span class="tag aceito">aceito</span>' : '') + (b.undone_by ? '<span class="tag">desfeito</span>' : '') + '</div>' +
        '<table class="t"><tr><th>Produto</th><th>Campo</th><th>Antes</th><th>Depois</th></tr>' + b.changes.map(function (c) {
          var ph = '';
          if (c.field === 'photos') { var o = []; var n = []; try { o = JSON.parse(c.old || '[]'); n = JSON.parse(c.new || '[]'); } catch (e) { } var add = n.filter(function (x) { return o.indexOf(x) < 0; }), rem = o.filter(function (x) { return n.indexOf(x) < 0; }); ph = (add.length ? '<br>+ ' + add.map(function (f) { return '<img alt="" style="width:34px;height:44px;object-fit:cover;vertical-align:middle" data-src="' + thumb(f) + '">'; }).join('') : '') + (rem.length ? '<br>− ' + rem.map(function (f) { return '<img alt="" style="width:34px;height:44px;object-fit:cover;vertical-align:middle;opacity:.6" data-src="' + thumb(f) + '">'; }).join('') : '') + (!add.length && !rem.length ? '<br>ordem alterada' : ''); }
          return '<tr><td><a href="#p/' + h(c.product_id) + '" data-a="open" data-id="' + h(c.product_id) + '">' + h(c.product_id) + '</a></td><td>' + h(FL[c.field] || c.field) + '</td><td>' + h(val(c, c.old)) + '</td><td>' + h(val(c, c.new)) + ph + '</td></tr>';
        }).join('') + '</table><div class="tools">' + (!b.undone_by && !b.undo_of ? (b.review ? '<button class="btn" data-a="review" data-b="' + b.id + '" data-v="">Reabrir</button>' : '<button class="btn gold" data-a="review" data-b="' + b.id + '" data-v="aceito">Aceitar</button>') + '<button class="btn warn" data-a="undoB" data-b="' + b.id + '">Desfazer</button>' : '') +
        Object.keys(prods).slice(0, 3).map(function (id) { return '<button class="btn" data-a="open" data-id="' + h(id) + '">Abrir ' + h(id) + '</button>'; }).join('') + '</div></div>';
    }).join('') + (l.length > 300 ? '<p class="note">Mostrando 300 de ' + l.length + '.</p>' : '');
  }

  // ------------------------------------------------------------------ events
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-a]'); if (!b || b.closest('.viewer') || b.closest('.modal')) return;
    var a = b.getAttribute('data-a'), v = b.getAttribute('data-v'), p = V.open ? P[V.open] : null;
    if (b.tagName === 'A') e.preventDefault();
    switch (a) {
      case 'tab': V.tab = v; V.limit = 40; render(); window.scrollTo(0, 0); break;
      case 'cat': V.cat = v; V.limit = 40; render(); break;
      case 'pcat': V.pcat = v; V.plimit = 90; render(); break;
      case 'reqbrand': V.cat = 'Bolsas'; V.brand = v; V.limit = 40; render(); break;
      case 'more': V.limit += 40; render(); break;
      case 'pmore': V.plimit += 90; render(); break;
      case 'open': if (b.getAttribute('data-id')) { flush(); openProduct(b.getAttribute('data-id')); } break;
      case 'close': history.back(); break;
      case 'logout': flush().then(function () { return api('/logout', {}); }).then(function () { location.href = BASE + '/'; }); break;
      case 'undo': if (S.undo) undoBatch(S.undo.id); break;
      case 'undoB': undoBatch(+b.getAttribute('data-b')); break;
      case 'status': act({ op: 'status', id: p.id, status: v }, { selecionado: 'Produto selecionado ✓', corrigir: 'Marcado: precisa de correção', rejeitado: 'Produto descartado', pendente: 'Voltou para pendente' }[v]).then(function () { openProduct(p.id, true); }); break;
      case 'prio': queue(p.id, 'priority', p.d.priority === v ? '' : v); p.d.priority = p.d.priority === v ? '' : v; $$('.prio button').forEach(function (x) { x.classList.toggle('on', x.getAttribute('data-v') === p.d.priority); }); flush(); break;
      case 'use': var k = b.getAttribute('data-k'); var inp = $('.sheet [data-k="' + k + '"] input, .sheet [data-k="' + k + '"] select'); if (inp) { inp.value = v; inp.dispatchEvent(new Event('input', { bubbles: true })); } break;
      case 'usesize':
        var o = p.ai.sizes[+b.getAttribute('data-i')], dm = o.dims_cm, set = {};
        set.width = dm.comprimento != null ? dm.comprimento : (dm.largura != null ? dm.largura : (dm.largura_max != null ? dm.largura_max : ''));
        set.height = dm.altura != null ? dm.altura : ''; set.depth = dm.profundidade != null ? dm.profundidade : (dm.comprimento != null && dm.largura != null ? dm.largura : '');
        Object.keys(set).forEach(function (k2) { var i2 = $('.sheet [data-k="' + k2 + '"] input'); if (i2 && set[k2] !== '') { i2.value = set[k2]; i2.dispatchEvent(new Event('input', { bubbles: true })); } });
        var sz = $('.sheet [data-k="size"] input'); if (sz && !sz.value) { sz.value = o.size; sz.dispatchEvent(new Event('input', { bubbles: true })); }
        toast('Medidas preenchidas — confira e salve'); break;
      case 'confirm': var cc = Object.assign({}, p.d.confirmed || {}); cc[b.getAttribute('data-k')] = true; p.d.confirmed = cc; queue(p.id, 'confirmed', cc); flush().then(function () { refreshOpenHeader(); openProduct(p.id, true); }); break;
      case 'savenow': flush().then(function (ok) { if (ok) toast('Alterações salvas ✓'); }); break;
      case 'viewer': viewer(p.d.photos, +b.getAttribute('data-i')); break;
      case 'pmenu': photoMenu(p, b.getAttribute('data-f'), +b.getAttribute('data-i')); break;
      case 'selstart': V.sel = {}; openProduct(p.id, true); selBar(); break;
      case 'selend': V.sel = null; var sb = $('.selbar'); if (sb) sb.remove(); openProduct(p.id, true); break;
      case 'pick': var f = b.getAttribute('data-f'); if (V.sel[f]) delete V.sel[f]; else V.sel[f] = 1; b.classList.toggle('sel', !!V.sel[f]); b.querySelector('.tick').textContent = V.sel[f] ? '✓' : ''; selBar(); break;
      case 'addphotos': photoPicker(p); break;
      case 'upload': uploadDialog(p.id); break;
      case 'uploadfree': uploadDialog(''); break;
      case 'merge': productPicker('Juntar com qual produto? (as fotos dele passam para este)', p.id, p.d.photos, function (other) { confirmBox('Juntar ' + other + ' a ' + p.id + '? As fotos de ' + other + ' passam para este produto.', function () { act({ op: 'merge', id: p.id, other: other }, 'Produtos juntados').then(function () { openProduct(p.id, true); }); }); }); break;
      case 'dup': productPicker('Este produto é duplicado de qual?', p.id, p.d.photos, function (other) { act({ op: 'dup', id: p.id, other: other }, 'Marcado como duplicado').then(function () { openProduct(p.id, true); }); }); break;
      case 'viewall': var list = photoList().map(function (x) { return x.id; }); viewer(list, list.indexOf(b.getAttribute('data-f')), { bar: allBar, onAct: allAct }); break;
      case 'atab': V.atab = v; render(); break;
      case 'acceptall': if (!CH) break; var ids = $$('#achg [data-batch]').filter(function (x) { return !x.classList.contains('undone'); }).map(function (x) { return +x.getAttribute('data-batch'); });
        api('/api/admin/review', { batches: ids, review: 'aceito' }).then(function () { toast(ids.length + ' alteração(ões) aceita(s)'); loadChanges(); }); break;
      case 'review': api('/api/admin/review', { batches: [+b.getAttribute('data-b')], review: v }).then(function () { loadChanges(); }); break;
      case 'backup': api('/api/admin/backup', {}).then(function (j) { $('#bk').textContent = j.ok ? 'Backup criado: ' + j.file : (j.error || 'Erro'); }); break;
    }
  });
  function allBar(f) {
    var o = OWN[f];
    return (o ? '<button class="btn" data-va="open">Abrir produto ' + h(o) + '</button><button class="btn" data-va="move">Pertence a outro produto</button>' : '<button class="btn" data-va="move">Associar a um produto</button>') + '<button class="btn" data-va="new">' + (o ? 'Separar em produto novo' : 'Criar produto com esta foto') + '</button>';
  }
  function allAct(a, f, el) {
    var o = OWN[f];
    if (a === 'open') { el.remove(); openProduct(o); return; }
    if (a === 'move') { productPicker(o ? 'Esta foto pertence a outro produto' : 'Associar a foto a um produto', o || '', [f], function (t) { el.remove(); if (t === '__new') return act({ op: 'create', photos: [f], category: o ? catOf(P[o]) : PH[f].cat }, 'Produto novo criado').then(render); act({ op: 'add_photos', id: t, photos: [f] }, 'Foto movida para ' + t).then(render); }, true); return; }
    if (a === 'new') { el.remove(); act({ op: 'create', photos: [f], category: o ? catOf(P[o]) : PH[f].cat }, 'Produto novo criado').then(render); }
  }
  function selBar() {
    var old = $('.selbar'); if (old) old.remove(); if (!V.sel || !V.open) return;
    var n = Object.keys(V.sel).length; var bar = document.createElement('div'); bar.className = 'selbar';
    bar.innerHTML = '<span>' + n + ' selecionada(s)</span><button class="btn" data-s="other"' + (n ? '' : ' disabled') + '>Pertencem a outro produto</button><button class="btn" data-s="split"' + (n ? '' : ' disabled') + '>Separar fotos</button><button class="btn" data-s="remove"' + (n ? '' : ' disabled') + '>Remover</button><button class="btn" data-s="end">Cancelar</button>';
    document.body.appendChild(bar);
    bar.addEventListener('click', function (e) {
      var b = e.target.closest('[data-s]'); if (!b) return; var p = P[V.open], fs = Object.keys(V.sel), s = b.getAttribute('data-s');
      if (s === 'end') { V.sel = null; bar.remove(); openProduct(p.id, true); return; }
      var done = function () { V.sel = null; bar.remove(); openProduct(p.id, true); };
      if (s === 'other') movePhotos(p, fs);
      if (s === 'split') act({ op: 'split', id: p.id, photos: fs }, 'Fotos separadas em um produto novo').then(done);
      if (s === 'remove') confirmBox('Remover ' + fs.length + ' foto(s) deste produto? Elas continuam na coleção.', function () { act({ op: 'remove_photos', id: p.id, photos: fs }, 'Fotos removidas do produto').then(done); });
    });
  }
  function undoBatch(id) {
    confirmBox('Desfazer esta alteração?', function () {
      flush().then(function () { return api('/api/action', { op: 'undo', batch: id }); }).then(function (j) {
        if (j.error) return toast(j.error, true);
        applyServer(j.products); S.undo = null; toast('Alteração desfeita ✓');
        if (V.open && P[V.open]) openProduct(V.open, true); else render();
        if (V.tab === 'admin') loadChanges();
      });
    });
  }
  document.addEventListener('input', function (e) {
    var t = e.target;
    if (t.matches('.sheet [data-k]')) { var k = t.getAttribute('data-k'); queue(V.open, k, t.value); t.closest('.f').classList.add('dirty'); return; }
    if (t.matches('[data-f="q"]')) { V.q = t.value; clearTimeout(t._t); t._t = setTimeout(function () { var pos = t.selectionStart; render(); var n = $('[data-f="q"]'); if (n) { n.focus(); n.setSelectionRange(pos, pos); } }, 350); }
  });
  document.addEventListener('change', function (e) {
    var t = e.target, f = t.getAttribute('data-f');
    if (t.matches('.sheet select[data-k]')) { flush(); return; }
    if (t.matches('.sheet [data-k]')) { flush(); return; }
    if (f && f !== 'q') { V[f] = t.value; V.limit = 40; if (f === 'afil' || f === 'awho') { var el = $('#achg'); if (el) el.innerHTML = changesHtml(); } else render(); }
  });
  window.addEventListener('popstate', function () {
    var m = /^#p\/(.+)$/.exec(location.hash);
    if (m && P[decodeURIComponent(m[1])]) openProduct(decodeURIComponent(m[1]), false);
    else if (V.open) closeProduct();
  });
  setInterval(function () {   // pick up changes made on another device (only while nothing is being edited)
    if (Object.keys(pending).length || saving || $('.modal') || $('.viewer') || document.visibilityState !== 'visible') return;
    var open = V.open, ver = open && P[open] ? P[open].v : null;
    load().then(function () { if (open && P[open] && P[open].v !== ver && !$('.sheet :focus')) openProduct(open, true); else if (!open) render(); });
  }, 60000);

  load().then(function () {
    render();
    var m = /^#p\/(.+)$/.exec(location.hash); if (m && P[decodeURIComponent(m[1])]) openProduct(decodeURIComponent(m[1]));
  }).catch(function (e) { $('#app').innerHTML = '<p class="boot">Não foi possível carregar. Recarregue a página.</p>'; });
})();
