// Pavenro 設計稿共用外框：左側主選單、每頁標題列的工具鈕、hash 路由與狀態切換。
// 用法：HTML 放 <nav class="nav" data-shell-nav></nav> 和 <div class="main"> 裡的 <section class="view" data-view="名稱">,
// 最後載入本檔再呼叫 Shell.init({ defaultView, aliases, navOf, onShow })。
// 網址 #畫面/狀態：狀態寫到 body[data-state], 畫面裡 data-state-show="empty error" 的元素只在那些狀態出現,
// data-state-hide 反之；沒有狀態時當作 default。
(() => {
  const svg = d => `<svg class="i" viewBox="0 0 24 24">${d}</svg>`;
  const icons = {
    home: '<path d="M4 11l8-6 8 6v8a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z"/>',
    list: '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
    board: '<rect x="4" y="4" width="5" height="16" rx="1"/><rect x="11" y="4" width="5" height="10" rx="1"/><path d="M18 4h2v7h-2z"/>',
    sched: '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',
    time: '<path d="M5 19V9M10 19V5M15 19v-7M20 19v-4"/>',
    notes: '<path d="M6 4h9l3 3v13H6z"/><path d="M9 11h6M9 15h4"/>',
    projects: '<path d="M4 7a2 2 0 0 1 2-2h4l2 2h6a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/>',
    settings: '<circle cx="12" cy="12" r="3"/><path d="M19 12a7 7 0 0 0-.1-1.2l2-1.5-2-3.4-2.3.9a7 7 0 0 0-2-1.2L14 3h-4l-.6 2.6a7 7 0 0 0-2 1.2l-2.3-.9-2 3.4 2 1.5a7 7 0 0 0 0 2.4l-2 1.5 2 3.4 2.3-.9a7 7 0 0 0 2 1.2L10 21h4l.6-2.6a7 7 0 0 0 2-1.2l2.3.9 2-3.4-2-1.5c.1-.4.1-.8.1-1.2z"/>'
  };
  // 主選單：各區塊分屬不同 HTML, data-nav 對應 Shell.init 的 navOf
  const items = [
    { nav: 'home', href: 'index.html#home', label: '今天', badge: '<span class="n hot">3</span>' },
    { nav: 'list', href: 'index.html#list', label: '任務' },
    { nav: 'board', href: 'index.html#board', label: '看板' },
    { nav: 'sched', href: 'project.html#schedule', label: '時程' },
    { nav: 'time', href: 'workspace.html#time', label: '工時報表' },
    { nav: 'notes', href: 'personal.html#notes', label: '紙條', badge: '<span class="n">2</span>' },
    'sep',
    { nav: 'projects', href: 'project.html#projects', label: '專案' }
  ];
  const link = it => `<a href="${it.href}" data-nav="${it.nav}" title="${it.label}">${svg(icons[it.icon || it.nav])}<span class="lb">${it.label}</span>${it.badge || ''}</a>`;
  const navHtml =
    `<div class="brand"><button class="collapse" id="navToggle" aria-label="收合選單" aria-expanded="true">${svg('<rect x="4" y="5" width="16" height="14" rx="2"/><path d="M10 5v14"/>')}</button><img src="../../../frontend/public-assets/brand/pavenro-mark-source.svg" alt=""><b class="lb">晨光工作室</b></div>` +
    `<button class="create" title="建立（C）" data-href="project.html#create">${svg('<path d="M12 5v14M5 12h14"/>')}<span class="lb">建立</span><span class="k lb">C</span></button>` +
    items.map(it => it === 'sep' ? '<div class="sep"></div>' : link(it)).join('') +
    `<div class="bottom">${link({ nav: 'workspace', icon: 'settings', href: 'workspace.html#ws-general', label: '工作空間設定' })}` +
    `<div class="me" data-href="auth-admin.html#account"><span class="av y">宇</span><span class="lb">王小宇<span class="muted"> · 管理者</span></span></div></div>`;

  // 標題列右側：搜尋、收件匣與唯一一處示意資料標示
  const toolsHtml = unread =>
    `<div class="tools"><button class="ib" aria-label="搜尋（/）" title="搜尋（/）" data-href="index.html#search">${svg('<circle cx="11" cy="11" r="6"/><path d="M20 20l-4-4"/>')}</button>` +
    `<button class="ib" aria-label="收件匣${unread ? `，${unread} 則未讀` : ''}" title="收件匣" data-href="personal.html#inbox">${svg('<path d="M4 13l2.5-7h11L20 13v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1z"/><path d="M4 13h5l1 2h4l1-2h5"/>')}${unread ? '<i class="dot"></i>' : ''}</button>` +
    `<span class="draft">設計稿・示意資料</span></div>`;
  const menuHtml = `<button class="ib menu" aria-label="開啟選單">${svg('<path d="M4 7h16M4 12h16M4 17h16"/>')}</button>`;
  const frag = html => document.createRange().createContextualFragment(html);

  function init({ defaultView = 'home', aliases = {}, navOf = {}, onShow = () => {}, unread = 3 } = {}) {
    // ?nav=mini 直接以收合狀態開啟；要在任何版面計算之前設好, 否則會播放收合動畫
    if (new URLSearchParams(location.search).get('nav') === 'mini') document.body.classList.add('mini');
    const nav = document.querySelector('[data-shell-nav]');
    if (nav) nav.append(frag(navHtml));
    document.querySelectorAll('.view > .ph').forEach(ph => {
      ph.prepend(frag(menuHtml));
      ph.append(frag(toolsHtml(unread)));
    });
    document.querySelectorAll('.ph .menu').forEach(b => b.addEventListener('click', () => document.body.classList.toggle('nav-open')));
    document.addEventListener('click', e => {
      const t = e.target.closest('[data-href]');
      if (t) location.href = t.dataset.href;
    });

    // 收合選單：按鈕永遠在左上角同一個位置
    const toggle = document.getElementById('navToggle');
    if (toggle) toggle.addEventListener('click', () => {
      const mini = document.body.classList.toggle('mini');
      toggle.setAttribute('aria-expanded', String(!mini));
    });

    function show() {
      const full = (location.hash || '#' + defaultView).slice(1);
      const [raw, state = ''] = full.split('/');
      let view = aliases[raw] || raw;
      if (!document.querySelector(`.view[data-view="${view}"]`)) view = defaultView;
      document.body.dataset.state = state;
      const cur = state || 'default';
      document.querySelectorAll('[data-state-show]').forEach(el => { el.hidden = !el.dataset.stateShow.split(' ').includes(cur); });
      document.querySelectorAll('[data-state-hide]').forEach(el => { el.hidden = el.dataset.stateHide.split(' ').includes(cur); });
      onShow(raw, view, state);
      document.querySelectorAll('.view').forEach(el => el.classList.toggle('on', el.dataset.view === view));
      document.querySelectorAll('[data-nav]').forEach(a => a.classList.toggle('on', a.dataset.nav === navOf[view]));
      document.body.classList.remove('nav-open');
      scrollTo(0, 0);
    }
    // 彈窗與側邊預覽：開啟時聚焦第一個欄位, Esc 走 [data-close], Tab 不跑出彈窗
    const openLayer = () => [...document.querySelectorAll('.view.on .scrim, .view.on .peek, .view.on .acmenu')].find(el => !el.hidden && el.offsetParent !== null);
    document.addEventListener('keydown', e => {
      const layer = openLayer();
      if (!layer) {
        if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) { e.preventDefault(); location.href = 'index.html#search'; }
        return;
      }
      if (e.key === 'Escape') {
        const close = layer.querySelector('[data-close]');
        if (close) close.click(); else location.hash = location.hash.split('/')[0];
      }
      if (e.key === 'Tab') {
        const items = [...layer.querySelectorAll('a[href], button, input, select, textarea')].filter(x => !x.disabled && x.offsetParent !== null);
        if (!items.length) return;
        if (e.shiftKey && document.activeElement === items[0]) { e.preventDefault(); items.at(-1).focus(); }
        else if (!e.shiftKey && document.activeElement === items.at(-1)) { e.preventDefault(); items[0].focus(); }
      }
    });
    // 開啟彈窗時聚焦第一個欄位；直接開彈窗網址與切換狀態都適用
    const focusLayer = () => setTimeout(() => {
      if (navigator.webdriver) return; // 截圖時不聚焦, 讓結果穩定
      const layer = openLayer();
      const first = layer && layer.querySelector('input:not([type=checkbox]):not([readonly]), textarea, select, button, a[href]');
      if (first) first.focus({ preventScroll: true });
    }, 0);
    addEventListener('hashchange', focusLayer);
    addEventListener('hashchange', show);
    show();
    focusLayer();
    requestAnimationFrame(() => requestAnimationFrame(() => document.body.classList.add('nav-anim')));
  }

  // 收件匣未讀數：頁面狀態改變時同步標題列的紅點與讀屏文字
  function setUnread(n) {
    document.querySelectorAll('.tools [data-href="personal.html#inbox"]').forEach(b => {
      b.setAttribute('aria-label', n ? `收件匣，${n} 則未讀` : '收件匣');
      const dot = b.querySelector('.dot');
      if (n && !dot) b.insertAdjacentHTML('beforeend', '<i class="dot"></i>');
      if (!n && dot) dot.remove();
    });
  }

  window.Shell = { init, setUnread };
})();
