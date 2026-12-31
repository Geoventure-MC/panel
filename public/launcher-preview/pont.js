/* Aperçu de l'UI Studio : fait tourner la vraie interface du launcher (copiée par tools/apercu-launcher.php) dans une
   page du panel, sans rien installer ni lancer. Remplace le pont Tauri et parle à l'éditeur par messages. */
(() => {
  'use strict';
  const editor = window.parent !== window ? window.parent : null;
  const tell = (msg) => editor && editor.postMessage(msg, location.origin);
  const json = (path) => fetch(`/${path}`, { headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : null)).catch(() => null);

  const plan = { id: 'balanced', ram_min_gb: 3, ram_max_gb: 6, jvm_args: [], render_distance: 12, cap_gb: 9, insufficient: false, warnings: [] };
  const account = {
    id: 1, username: 'Aperçu', uuid: '00000000-0000-0000-0000-000000000001', access_token: '', email_verified: true, money: 1234, banned: false,
    role: { name: 'Joueur', color: '#d6b26e' }, site_url: location.origin, skin_url: null,
  };
  const accounts = { accounts: [{ key: 'apercu#1', id: 1, username: 'Aperçu', skin_url: null, site_url: location.origin, role: null, active: true, needs_login: false }], active: 'apercu#1' };
  const sampleWonder = { current: { name: 'Merveille du mois', theme: 'Exemple', phase: 'open', closesAt: Date.now() + 864e5, ranking: [] }, past: [] };
  const sampleHistory = { points: [2, 5, 9, 14, 18, 12, 7].map((players, i) => ({ t: i, players })), peakHours: [20, 21] };

  const answers = {
    // Vraie configuration publique du panel ; la maintenance est ignorée pour garder un aperçu complet.
    fetch_panel_config: async () => {
      const real = await json('utils/api');
      const config = { game_version: '1.20.1', loader: { enable: true, type: 'forge', build: '' }, servers: [], ignored: [], ...(real || {}) };
      return { offline: false, config: { ...config, maintenance: false, whitelist_activate: false, email_verified: false, ui_layout: null } };
    },
    panel_get: async (a) => {
      const real = await json(a.endpoint);
      if (a.endpoint === 'utils/wonder' && !(real && real.current)) return sampleWonder;
      if (a.endpoint === 'utils/servers-history' && !(real && real.points && real.points.length > 1)) return sampleHistory;
      return real || [];
    },
    fetch_news: () => ['Une actualité du site', 'Une autre actualité'].map((title, i) => ({ title, link: 'https://geoventure.fr/', description: 'Exemple : ici s’affichent les articles du site.', image: null, published: new Date(Date.now() - i * 864e5).toISOString(), author: 'Équipe' })),
    azuriom_restore_session: () => ({ verified_online: true, account }),
    azuriom_list_accounts: () => accounts,
    get_system_overview: () => ({ total_ram_gb: 16, free_ram_gb: 10, cpu_cores: 8, cpu_name: 'Processeur', os: 'Aperçu', recommended_profile: 'balanced', plan }),
    game_status: () => ({ launching: false, running: false }),
    get_logs: () => ['Aperçu de l’UI Studio : rien n’est lancé ni installé.'],
    community_mods_installed: () => [],
    tray_settings: () => ({ tray: true, close_to_tray: false, autostart: false }),
    detect_gpus: () => ({ gpus: [], only_integrated: false }),
    check_launcher_update: () => ({ current: 'aperçu', available: false }),
    list_content: () => ({ entries: [], shader_loader: false, shaders_enabled: false, shader_pack: null }),
    detect_jdks: () => [],
    get_panel_url: () => ({ current: `${location.origin}/`, default: `${location.origin}/` }),
    optional_mods_state: () => ({}),
    social_heartbeat: () => ({
      me: { id: 1, username: 'Aperçu', site_host: location.host }, incoming_requests: [], outgoing_requests: [], blocked: [], party: null, party_invites: [], unread_dm_total: 0,
      friends: [{ id: 2, username: 'Exemple', site_host: location.host, status: 'online', unread_count: 0 }],
    }),
    social_messages_get: () => ({ messages: [] }),
    launch_instance: () => { throw new Error('Aperçu : le jeu ne se lance pas ici.'); },
  };
  window.__TAURI__ = {
    core: { invoke: async (cmd, args) => (answers[cmd] ? answers[cmd](args || {}) : null), convertFileSrc: (p) => p },
    event: { listen: async () => () => {} },
    app: { getVersion: async () => 'aperçu' },
  };

  // Réglages à part de ceux d'un vrai launcher, et aucune question posée au visiteur.
  try { localStorage.setItem('nexus_rust_settings', JSON.stringify({ telemetry: false })); } catch (_) { /* stockage refusé */ }

  const style = document.createElement('style');
  style.textContent = `
    [data-ui] { outline: 1px dashed transparent; outline-offset: 4px; cursor: grab; }
    [data-ui]:hover { outline-color: rgba(125, 180, 255, .65); }
    [data-ui].studio-on { outline: 2px solid #7db4ff; }
    [data-ui].studio-drag { opacity: .4; }
    .studio-line { height: 4px; border-radius: 2px; background: #7db4ff; }
    [data-zone]:empty { display: flex !important; min-height: 40px; border: 1px dashed rgba(125, 180, 255, .4); border-radius: 8px; }`;

  let api = null; let pending = null; let selected = null; let dragged = null;
  const line = document.createElement('div'); line.className = 'studio-line';
  const mark = () => document.querySelectorAll('[data-ui]').forEach((n) => {
    n.classList.toggle('studio-on', n.dataset.ui === selected);
    n.draggable = !!n.closest('[data-zone]');
  });
  const show = (msg) => {
    if (msg.nexus === 'layout') { api.setLayout(msg.layout); mark(); }
    if (msg.nexus === 'page') {
      document.getElementById('login-screen').classList.toggle('hidden', msg.page !== 'login');
      if (msg.page !== 'login') api.showPage(msg.page);
    }
    if (msg.nexus === 'select') {
      selected = msg.id; mark();
      const node = selected && document.querySelector(`[data-ui="${selected}"]`);
      if (node) node.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
  };

  // Appelé par app.js une fois l'interface prête.
  window.__NEXUS_APERCU__ = (hooks) => { api = hooks; if (pending) show(pending); mark(); tell({ nexus: 'ready' }); };
  window.addEventListener('message', (e) => {
    if (e.origin !== location.origin || e.source !== editor || !e.data || !e.data.nexus) return;
    if (api) show(e.data); else if (e.data.nexus === 'layout') pending = e.data;
  });

  document.addEventListener('DOMContentLoaded', () => document.head.append(style));
  document.addEventListener('click', (e) => {
    const node = e.target.closest('[data-ui]');
    if (!node) return;
    e.preventDefault(); e.stopPropagation(); // dans l'aperçu, cliquer un bloc le choisit
    tell({ nexus: 'select', id: node.dataset.ui });
  }, true);
  document.addEventListener('dragstart', (e) => {
    const node = e.target.closest && e.target.closest('[data-ui]');
    if (!node) return;
    dragged = node; node.classList.add('studio-drag');
    e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', node.dataset.ui);
  });
  document.addEventListener('dragover', (e) => {
    const zone = dragged && e.target.closest('[data-zone]');
    if (!zone) return;
    e.preventDefault();
    const after = [...zone.children].find((n) => n.dataset.ui && n !== dragged && n.offsetParent && e.clientY < n.getBoundingClientRect().top + n.offsetHeight / 2);
    zone.insertBefore(line, after || null);
  });
  document.addEventListener('drop', (e) => {
    if (!dragged || !line.parentNode) return;
    e.preventDefault();
    let next = line.nextElementSibling;
    while (next && (!next.dataset.ui || next === dragged)) next = next.nextElementSibling;
    tell({ nexus: 'move', id: dragged.dataset.ui, zone: line.parentNode.dataset.zone, before: next ? next.dataset.ui : null });
  });
  document.addEventListener('dragend', () => { if (dragged) dragged.classList.remove('studio-drag'); dragged = null; line.remove(); });
})();
