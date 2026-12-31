/* UI Studio : éditeur de l'apparence du launcher. Les règles (blocs connus, longueurs, contraste) viennent de
   launcher-preview/ui-layout.js, le fichier que le launcher exécute lui-même ; le serveur revérifie tout. */
(() => {
  'use strict';
  const S = window.STUDIO; const U = window.UILAYOUT; const t = S.t;
  const $ = (id) => document.getElementById(id);
  const root = $('studio-controls');
  const frame = $('studio-frame');

  let layout = U.normalize(S.layout);
  let versions = S.versions;
  let tab = 'theme'; let selected = null; let ready = false; let saved = JSON.stringify(layout);
  const past = []; const future = [];

  // ---- Petits outils d'affichage : tout texte passe par textContent ----
  const el = (tag, props = {}, ...children) => {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(props)) {
      if (k === 'on') for (const [ev, fn] of Object.entries(v)) n.addEventListener(ev, fn);
      else if (k === 'data') Object.assign(n.dataset, v);
      else if (k in n && k !== 'list') n[k] = v; else n.setAttribute(k, v);
    }
    n.append(...children.filter((c) => c !== null && c !== undefined));
    return n;
  };
  const bi = (name) => el('i', { className: `bi ${name}`, ariaHidden: 'true' });
  const field = (label, control, hint) => {
    if (!control.id) control.id = `s-${Math.random().toString(36).slice(2, 9)}`;
    return el('div', { className: 'mb-3' }, el('label', { className: 'form-label', htmlFor: control.id }, label), control, hint ? el('div', { className: 'form-text' }, hint) : null);
  };
  const iconButton = (icon, title, fn, disabled = false) => el('button', { type: 'button', className: 'btn btn-sm btn-outline-secondary', title, ariaLabel: title, disabled, on: { click: fn } }, bi(icon));
  const select = (value, options, fn) => {
    const s = el('select', { className: 'form-select', on: { change: () => fn(s.value) } }, ...options.map(([v, l]) => el('option', { value: v }, l)));
    s.value = value; return s;
  };
  const newId = (prefix) => `${prefix}_${Array.from(crypto.getRandomValues(new Uint8Array(8)), (b) => (b % 36).toString(36)).join('')}`;
  const blockName = (id) => (layout.blocks[id] ? layout.blocks[id].title || layout.blocks[id].button || t.block : t.blocks[id] || id);

  // ---- État ----
  const send = (msg) => { if (ready) frame.contentWindow.postMessage(msg, location.origin); };
  function status() {
    const dirty = JSON.stringify(layout) !== saved;
    $('studio-dirty').textContent = dirty ? t.dirty : t.saved;
    $('studio-dirty').className = `nexus-badge has-dot ${dirty ? 'is-warning' : 'is-success'}`;
    $('studio-undo').disabled = !past.length; $('studio-redo').disabled = !future.length;
    const c = { ...U.BASE };
    for (const k of Object.keys(c)) if (layout.theme[k]) c[k] = layout.theme[k];
    const bad = [];
    if (U.luminance(c.bg) > 0.12 || U.luminance(c.panel) > 0.12) bad.push(t.problems.dark);
    for (const [k, min] of Object.entries({ text: 4.5, muted: 4.5, accent: 3, gold: 3 })) if (Math.min(U.contrast(c[k], c.bg), U.contrast(c[k], c.panel)) < min) bad.push(t.problems[k]);
    $('studio-problems').replaceChildren(...bad.map((b) => el('div', {}, bi('bi-exclamation-triangle me-1'), b)));
    $('studio-problems').hidden = !bad.length;
    $('studio-test').disabled = $('studio-publish').disabled = bad.length > 0;
  }
  /** Modification : garde l'état précédent, met l'aperçu à jour. `group` fusionne une même saisie en une seule étape. */
  let lastGroup = null;
  function change(fn, { group = null, redraw = true } = {}) {
    const before = JSON.stringify(layout);
    fn(layout);
    if (JSON.stringify(layout) === before) return;
    if (!group || group !== lastGroup) { past.push(before); if (past.length > 80) past.shift(); }
    lastGroup = group; future.length = 0;
    send({ nexus: 'layout', layout }); status();
    if (redraw) draw();
  }
  function travel(from, to) {
    if (!from.length) return;
    to.push(JSON.stringify(layout)); layout = JSON.parse(from.pop()); lastGroup = null;
    send({ nexus: 'layout', layout }); status(); draw();
  }
  const preview = (page) => { document.querySelectorAll('#studio-pages button').forEach((b) => b.classList.toggle('active', b.dataset.page === page)); send({ nexus: 'page', page }); };
  function choose(id, fromPreview = false) {
    selected = id;
    if (fromPreview) { const page = layout.pages.find((p) => p.blocks.includes(id)); setTab(page ? 'pages' : 'home'); } else draw();
    send({ nexus: 'select', id });
    const row = root.querySelector(`[data-row="${id}"]`);
    if (row) row.scrollIntoView({ block: 'nearest' });
  }

  // ---- Listes de blocs ----
  const listOf = (zone) => layout.home.zones[zone] || (layout.pages.find((p) => p.id === zone) || {}).blocks;
  function move(id, zone, before) {
    // Un bloc fourni appartient à l'accueil ; une page n'accueille que des blocs ajoutés, en nombre limité.
    const target = listOf(zone);
    if (!target || id === before) return;
    if (!layout.home.zones[zone] && (!layout.blocks[id] || (!target.includes(id) && target.length >= U.MAX.pageBlocks))) return;
    change((l) => {
      for (const list of [...Object.values(l.home.zones), ...l.pages.map((p) => p.blocks)]) { const i = list.indexOf(id); if (i >= 0) list.splice(i, 1); }
      const list = listOf(zone); const at = before ? list.indexOf(before) : -1;
      list.splice(at < 0 ? list.length : at, 0, id);
    });
  }
  function addBlock(zone, preset) {
    if (Object.keys(layout.blocks).length >= U.MAX.blocks) return;
    const id = newId('c');
    selected = id;
    change((l) => {
      l.blocks[id] = { title: t.newBlock, text: '', icon: '', image: null, button: '', url: null, style: 'carte', half: false, ...preset };
      listOf(zone).push(id);
    });
    send({ nexus: 'select', id });
  }
  function removeBlock(id) {
    change((l) => {
      for (const list of [...Object.values(l.home.zones), ...l.pages.map((p) => p.blocks)]) { const i = list.indexOf(id); if (i >= 0) list.splice(i, 1); }
      delete l.blocks[id];
    });
  }

  let dragId = null;
  function zoneList(zone, title) {
    const ids = listOf(zone);
    const ul = el('ul', { className: 'studio-list', data: { zone }, on: {
      dragover: (e) => { if (dragId) e.preventDefault(); },
      drop: (e) => { e.preventDefault(); const row = e.target.closest('[data-row]'); if (dragId) move(dragId, zone, row ? row.dataset.row : null); },
    } }, ...ids.map((id, i) => {
      const custom = !!layout.blocks[id]; const hidden = layout.home.hidden.includes(id);
      const li = el('li', { className: `studio-row${selected === id ? ' is-on' : ''}${hidden ? ' is-hidden' : ''}`, draggable: true, data: { row: id }, on: {
        dragstart: (e) => { dragId = id; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', id); },
        dragend: () => { dragId = null; },
      } },
      el('div', { className: 'studio-row-head' },
        el('i', { className: 'bi bi-grip-vertical text-body-secondary', ariaHidden: 'true' }),
        el('button', { type: 'button', className: 'studio-row-name', on: { click: () => choose(selected === id ? null : id) } }, blockName(id)),
        iconButton('bi-arrow-up', t.up, () => move(id, zone, ids[i - 1]), i === 0),
        iconButton('bi-arrow-down', t.down, () => move(id, zone, ids[i + 2] || null), i === ids.length - 1),
        custom ? iconButton('bi-trash', t.remove, () => removeBlock(id))
          : iconButton(hidden ? 'bi-eye-slash' : 'bi-eye', U.LOCKED.includes(id) ? t.locked : (hidden ? t.show : t.hide),
            () => change((l) => { l.home.hidden = hidden ? l.home.hidden.filter((x) => x !== id) : [...l.home.hidden, id]; }), U.LOCKED.includes(id))),
      selected === id ? (custom ? blockForm(id, zone) : placeForm(id, zone)) : null);
      return li;
    }));
    return el('section', { className: 'mb-3' }, title ? el('h3', { className: 'studio-title' }, title) : null, ul);
  }
  const zoneOptions = (id) => [...U.ZONES.map((z) => [z, t.zones[z]]), ...(layout.blocks[id] ? layout.pages.map((p) => [p.id, `${t.page} : ${p.title}`]) : [])];
  const placeForm = (id, zone) => el('div', { className: 'studio-form' }, field(t.place, select(zone, zoneOptions(id), (z) => move(id, z, null))));

  const input = (value, fn, props = {}) => {
    const n = el(props.rows ? 'textarea' : 'input', { className: 'form-control', ...props }); n.value = value || '';
    n.addEventListener('input', () => fn(n.value, n)); return n;
  };
  /** Adresse https : une valeur refusée est signalée et n'entre pas dans la mise en page. */
  const urlInput = (value, group, set) => input(value, (v, n) => {
    const ok = v === '' || (/^https:\/\/[^\s/]+/i.test(v) && v.length <= 500 && !/^https:\/\/[^/]*@/i.test(v));
    n.classList.toggle('is-invalid', !ok);
    if (ok) change(() => set(v || null), { group, redraw: false });
  }, { type: 'url', placeholder: 'https://', maxLength: 500 });
  const imageField = (label, value, group, set) => {
    const file = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', className: 'form-control form-control-sm mt-1', ariaLabel: `${label} : ${t.upload}` });
    file.addEventListener('change', async () => {
      if (!file.files[0]) return;
      const body = new FormData(); body.append('image', file.files[0]); file.disabled = true;
      const r = await call(S.urls.image, body);
      file.disabled = false;
      if (r) change(() => set(r.url));
    });
    const box = field(label, urlInput(value, group, set), t.imageHint); box.append(file); return box;
  };
  function iconPicker(value, set) {
    const names = S.icons; const box = el('div', { className: 'studio-icons', role: 'group', ariaLabel: t.icon });
    for (const name of ['', ...names]) {
      box.append(el('button', { type: 'button', title: name || t.none, ariaLabel: name || t.none, ariaPressed: String(value === name), className: value === name ? 'is-on' : '', on: { click: () => change(() => set(name)) } }, name ? window.ICONS.icon(name) : '—'));
    }
    return el('div', { className: 'mb-3' }, el('div', { className: 'form-label' }, t.icon), box);
  }
  function blockForm(id, zone) {
    const b = () => layout.blocks[id]; const g = (k) => ({ group: `${id}.${k}`, redraw: false });
    const onPage = !layout.home.zones[zone];
    return el('div', { className: 'studio-form' },
      field(t.title, input(b().title, (v, n) => { change(() => { b().title = v; }, g('title')); n.closest('li').querySelector('.studio-row-name').textContent = blockName(id); }, { maxLength: 60 })),
      field(t.text, input(b().text, (v) => change(() => { b().text = v; }, g('text')), { rows: 3, maxLength: 600 })),
      field(t.style, select(b().style, Object.entries(t.styles), (v) => change(() => { b().style = v; }))),
      imageField(t.image, b().image, `${id}.image`, (v) => { b().image = v; }),
      field(t.button, input(b().button, (v) => change(() => { b().button = v; }, g('button')), { maxLength: 40 })),
      field(t.link, urlInput(b().url, `${id}.url`, (v) => { b().url = v; }), t.linkHint),
      iconPicker(b().icon, (v) => { b().icon = v; }),
      onPage ? check(t.half, b().half, (v) => change(() => { b().half = v; })) : null,
      field(t.place, select(zone, zoneOptions(id), (z) => move(id, z, null))));
  }
  function check(label, value, fn, disabled = false) {
    const id = `s-${Math.random().toString(36).slice(2, 9)}`;
    return el('div', { className: 'form-check form-switch mb-2' }, el('input', { type: 'checkbox', className: 'form-check-input', id, checked: value, disabled, on: { change: (e) => fn(e.target.checked) } }), el('label', { className: 'form-check-label', htmlFor: id }, label));
  }
  function range(label, value, min, max, unit, group, set) {
    const out = el('output', { className: 'ms-2 text-body-secondary' }, `${value} ${unit}`);
    const r = el('input', { type: 'range', className: 'form-range', min, max, id: `s-${group}` }); r.value = value;
    r.addEventListener('input', () => { out.textContent = `${r.value} ${unit}`; change(() => set(Number(r.value)), { group, redraw: false }); });
    return el('div', { className: 'mb-3' }, el('label', { className: 'form-label', htmlFor: r.id }, label), out, r);
  }

  // ---- Onglets ----
  const tabs = {
    theme() {
      const th = layout.theme;
      const presets = el('div', { className: 'studio-presets' }, ...S.presets.map((p) => el('button', { type: 'button', on: { click: () => change((l) => { for (const k of Object.keys(U.BASE)) l.theme[k] = p.colors ? p.colors[k] : null; }) } },
        el('span', { className: 'studio-swatches' }, ...['bg', 'panel', 'accent', 'gold'].map((k) => { const s = el('span'); s.style.background = (p.colors || U.BASE)[k]; return s; })), p.name)));
      const colors = Object.keys(U.BASE).map((k) => {
        const c = el('input', { type: 'color', className: 'form-control form-control-color', id: `s-color-${k}` }); c.value = th[k] || U.BASE[k];
        const back = iconButton('bi-arrow-counterclockwise', t.original, () => change((l) => { l.theme[k] = null; }), !th[k]);
        c.addEventListener('input', () => { back.disabled = false; change((l) => { l.theme[k] = c.value; }, { group: `color.${k}`, redraw: false }); });
        return el('div', { className: 'studio-color' }, el('label', { htmlFor: c.id }, t.colors[k]), c, back);
      });
      return [
        el('h3', { className: 'studio-title' }, t.presets), presets,
        el('h3', { className: 'studio-title mt-3' }, t.colorsTitle), ...colors, el('p', { className: 'form-text' }, t.accentHint),
        range(t.radius, th.radius ?? 18, 0, 28, 'px', 'radius', (v) => { layout.theme.radius = v; }),
        field(t.font, select(th.font, U.FONTS.map((f) => [f, t.fonts[f]]), (v) => change((l) => { l.theme.font = v; }))),
        imageField(t.background, th.image, 'theme.image', (v) => { layout.theme.image = v; }),
        range(t.opacity, th.image_opacity, 0, 60, '%', 'opacity', (v) => { layout.theme.image_opacity = v; }),
        check(t.glow, th.glow, (v) => change((l) => { l.theme.glow = v; })),
      ];
    },
    home() {
      return [
        el('p', { className: 'form-text mt-0' }, t.homeHint),
        ...U.ZONES.map((z) => zoneList(z, t.zones[z])),
        addMenu('principal'),
        field(t.side, select(layout.home.side, [['droite', t.right], ['gauche', t.left]], (v) => change((l) => { l.home.side = v; }))),
        range(t.sideWidth, layout.home.side_width, 260, 420, 'px', 'side', (v) => { layout.home.side_width = v; }),
      ];
    },
    nav() {
      return [
        field(t.navSide, select(layout.nav.side, [['gauche', t.left], ['droite', t.right]], (v) => change((l) => { l.nav.side = v; }))),
        el('h3', { className: 'studio-title' }, t.navButtons),
        ...U.NAV_HIDEABLE.map((id) => check(t.nav[id], !layout.nav.hidden.includes(id), (v) => change((l) => { l.nav.hidden = v ? l.nav.hidden.filter((x) => x !== id) : [...l.nav.hidden, id]; }))),
        el('p', { className: 'form-text' }, t.navHint),
      ];
    },
    texts() {
      return [el('p', { className: 'form-text mt-0' }, t.textsHint), ...Object.entries(U.TEXTS).map(([k, max]) => field(t.texts[k], input(layout.texts[k], (v) => change((l) => { if (v.trim()) l.texts[k] = v; else delete l.texts[k]; }, { group: `text.${k}`, redraw: false }), { maxLength: max, placeholder: t.defaults[k] || '' })))];
    },
    pages() {
      return [
        el('p', { className: 'form-text mt-0' }, t.pagesHint),
        ...layout.pages.map((p, i) => el('div', { className: 'studio-page' },
          el('div', { className: 'd-flex gap-1 mb-2' }, el('strong', { className: 'me-auto' }, p.title), iconButton('bi-eye', t.see, () => preview(p.id)),
            iconButton('bi-trash', t.remove, () => { if (!p.blocks.length || confirm(t.confirmPage)) change((l) => { l.pages.splice(i, 1); p.blocks.forEach((b) => delete l.blocks[b]); }); })),
          field(t.title, input(p.title, (v, n) => { n.classList.toggle('is-invalid', !v.trim()); if (v.trim()) { change((l) => { l.pages[i].title = v; }, { group: `${p.id}.title`, redraw: false }); pageButtons(); } }, { maxLength: 30 })),
          iconPicker(p.icon, (v) => { layout.pages[i].icon = v || 'document-text'; }),
          zoneList(p.id, t.content), addMenu(p.id))),
        el('button', { type: 'button', className: 'btn btn-outline-primary w-100', disabled: layout.pages.length >= U.MAX.pages, on: { click: () => { const id = newId('p'); change((l) => { l.pages.push({ id, title: t.newPage, icon: 'document-text', blocks: [] }); }); preview(id); } } }, bi('bi-plus-lg me-1'), t.addPage),
      ];
    },
    versions() {
      return [
        el('p', { className: 'form-text mt-0' }, t.versionsHint),
        ...(versions.length ? versions.map((v) => el('div', { className: 'studio-version' },
          el('div', {}, el('strong', {}, v.cible === 'test' ? t.channelTest : t.channelStable), v.en_ligne ? el('span', { className: 'nexus-badge is-success ms-2' }, t.live) : null,
            el('div', { className: 'form-text mt-0' }, `${v.date} · ${v.auteur}${v.note ? ` · ${v.note}` : ''}`)),
          el('button', { type: 'button', className: 'btn btn-sm btn-outline-secondary', on: { click: async () => { const r = await call(S.urls.version.replace('0', v.id), null, 'GET'); if (r) { change((l) => replace(l, r.layout)); note(t.loaded); } } } }, t.load))) : [el('p', {}, t.noVersion)]),
        el('h3', { className: 'studio-title mt-3' }, t.file),
        el('div', { className: 'd-flex gap-2 mb-3' },
          el('button', { type: 'button', className: 'btn btn-sm btn-outline-secondary', on: { click: exportFile } }, bi('bi-download me-1'), t.exportFile),
          el('label', { className: 'btn btn-sm btn-outline-secondary mb-0' }, bi('bi-upload me-1'), t.importFile, el('input', { type: 'file', accept: '.json,application/json', className: 'visually-hidden', on: { change: importFile } }))),
        el('h3', { className: 'studio-title' }, t.original),
        el('div', { className: 'd-flex flex-wrap gap-2' }, ...['test', 'stable'].map((c) => el('button', { type: 'button', className: 'btn btn-sm btn-outline-danger', on: { click: async () => {
          if (!confirm(c === 'test' ? t.confirmResetTest : t.confirmResetStable)) return;
          const r = await call(S.urls.reset, { cible: c }); if (r) { versions = r.versions; change((l) => replace(l, r.layout), { redraw: false }); draw(); note(t.published); }
        } } }, c === 'test' ? t.resetTest : t.resetStable))),
      ];
    },
  };
  const addMenu = (zone) => el('div', { className: 'studio-add' }, ...Object.entries({
    text: ['bi-card-text', { title: t.newBlock, text: t.sampleText }],
    link: ['bi-box-arrow-up-right', { title: t.newBlock, button: t.sampleButton, url: 'https://geoventure.fr/' }],
    image: ['bi-image', { title: '', image: null, text: t.sampleImage }],
    note: ['bi-megaphone', { title: t.newBlock, text: t.sampleText, style: 'accent' }],
  }).map(([k, [icon, preset]]) => el('button', { type: 'button', className: 'btn btn-sm btn-outline-primary', disabled: Object.keys(layout.blocks).length >= U.MAX.blocks || (!layout.home.zones[zone] && listOf(zone).length >= U.MAX.pageBlocks), on: { click: () => addBlock(zone, preset) } }, bi(`${icon} me-1`), t.add[k])));
  const replace = (l, next) => { const n = U.normalize(next); for (const k of Object.keys(l)) delete l[k]; Object.assign(l, n); };

  function exportFile() {
    const a = el('a', { href: URL.createObjectURL(new Blob([JSON.stringify(layout, null, 2)], { type: 'application/json' })), download: 'apparence-launcher.json' });
    a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  }
  async function importFile(e) {
    try {
      const raw = JSON.parse(await e.target.files[0].text());
      if (!raw || raw.version !== 1) throw new Error();
      change((l) => replace(l, raw)); note(t.loaded);
    } catch (_) { note(t.badFile, true); }
  }

  // ---- Serveur ----
  function note(text, error = false) { const n = $('studio-note'); n.textContent = text; n.className = `alert py-2 ${error ? 'alert-danger' : 'alert-success'}`; n.hidden = false; clearTimeout(note.timer); note.timer = setTimeout(() => { n.hidden = true; }, error ? 12000 : 5000); }
  async function call(url, body, method = 'POST') {
    try {
      const form = body instanceof FormData;
      const r = await fetch(url, { method, body: body ? (form ? body : JSON.stringify(body)) : undefined, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': S.csrf, ...(form || !body ? {} : { 'Content-Type': 'application/json' }) } });
      if (r.status === 401 || r.status === 419 || r.redirected) throw new Error(t.session);
      const data = await r.json();
      if (!r.ok) throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : t.failed);
      return data;
    } catch (err) { note(err instanceof SyntaxError || err instanceof TypeError ? t.failed : err.message, true); return null; }
  }
  /** Le serveur renvoie la version nettoyée : c'est elle qui devient l'état « enregistré ». */
  const busy = async (fn) => { const bs = document.querySelectorAll('.studio-server'); bs.forEach((b) => { b.disabled = true; }); await fn(); bs.forEach((b) => { b.disabled = false; }); status(); };
  async function save() {
    const sent = JSON.stringify(layout); const r = await call(S.urls.save, { layout });
    if (!r) return false;
    if (JSON.stringify(layout) === sent) { layout = U.normalize(r.layout); saved = JSON.stringify(layout); } else saved = sent;
    versions = r.versions; return true;
  }
  async function publish(cible) {
    const note_ = prompt(cible === 'test' ? t.askTest : t.askStable, '');
    if (note_ === null || !await save()) return;
    const r = await call(S.urls.publish, { layout, cible, note: note_.slice(0, 120) });
    if (r) { versions = r.versions; if (tab === 'versions') draw(); note(cible === 'test' ? t.publishedTest : t.published); }
  }

  // ---- Page ----
  function pageButtons() {
    const now = (document.querySelector('#studio-pages .active') || {}).dataset; const current = now ? now.page : 'home';
    const pages = [['home', t.pageHome], ['login', t.pageLogin], ...layout.pages.map((p) => [p.id, p.title])];
    $('studio-pages').replaceChildren(...pages.map(([id, name]) => el('button', { type: 'button', className: `btn btn-sm btn-outline-secondary${id === current ? ' active' : ''}`, data: { page: id }, on: { click: () => preview(id) } }, name)));
    if (!pages.some(([id]) => id === current)) preview('home');
  }
  function draw() {
    const top = root.scrollTop;
    root.replaceChildren(...tabs[tab]()); root.scrollTop = top; pageButtons();
  }
  function setTab(name) {
    tab = name; lastGroup = null;
    document.querySelectorAll('#studio-tabs button').forEach((b) => { const on = b.dataset.tab === name; b.classList.toggle('active', on); b.setAttribute('aria-selected', String(on)); });
    root.scrollTop = 0; draw();
  }
  /** L'aperçu garde la taille d'une vraie fenêtre de launcher, réduite pour tenir dans la page. */
  function fit() {
    const box = $('studio-stage'); const [w, h] = $('studio-size').value.split('x').map(Number);
    const k = Math.min(1, box.clientWidth / w);
    Object.assign(frame.style, { width: `${w}px`, height: `${h}px`, transform: `scale(${k})` }); box.style.height = `${Math.ceil(h * k)}px`;
  }
  window.addEventListener('message', (e) => {
    if (e.origin !== location.origin || e.source !== frame.contentWindow || !e.data) return;
    if (e.data.nexus === 'ready') { ready = true; send({ nexus: 'layout', layout }); $('studio-wait').hidden = true; }
    if (e.data.nexus === 'select') choose(String(e.data.id), true);
    if (e.data.nexus === 'move') { selected = String(e.data.id); move(selected, String(e.data.zone), e.data.before); }
  });
  document.querySelectorAll('#studio-tabs button').forEach((b) => b.addEventListener('click', () => setTab(b.dataset.tab)));
  $('studio-undo').addEventListener('click', () => travel(past, future));
  $('studio-redo').addEventListener('click', () => travel(future, past));
  $('studio-save').addEventListener('click', () => busy(async () => { if (await save()) note(t.draftSaved); }));
  $('studio-test').addEventListener('click', () => busy(() => publish('test')));
  $('studio-publish').addEventListener('click', () => busy(() => publish('stable')));
  $('studio-size').addEventListener('change', fit);
  new ResizeObserver(fit).observe($('studio-stage'));
  document.addEventListener('keydown', (e) => {
    if (!(e.ctrlKey || e.metaKey) || /^(INPUT|TEXTAREA)$/.test(e.target.tagName)) return;
    if (e.key === 'z') { e.preventDefault(); travel(past, future); } else if (e.key === 'y') { e.preventDefault(); travel(future, past); }
  });
  window.addEventListener('beforeunload', (e) => { if (JSON.stringify(layout) !== saved) e.preventDefault(); });
  setTab('theme'); status(); fit();
  frame.src = S.urls.preview;
})();
