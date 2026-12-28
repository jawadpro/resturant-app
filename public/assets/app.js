/* MFD Books — browser app. All data comes from and goes to the Laravel API; the server checks every permission. */
(() => {
'use strict';

/* ---------- state ---------- */
let TODAY = '', FIRST = '', CFG = null, ME = null, NIGHTS = {}, PAY = null, PAYC = [], ACT = [], USERS = [], LASTCOUNT = null, PREVCOUNT = null, PENDING = 0;
let INC = [], EXP = [], EXPK = {}, INCK = {}, MONTHS = [];
const UI = { lang: 'en', view: 'dash', month: '', date: '', rep: { type: 'daily', from: '', to: '' }, preview: null, imp: null, loginMsg: '' };
try { UI.entView = localStorage.getItem('books-entview') || 'list'; } catch (x) { UI.entView = 'list'; }
try { UI.lang = localStorage.getItem('mfd-lang') || 'en'; } catch (e) {}

/* ---------- utils ---------- */
const uid = () => Math.random().toString(36).slice(2, 12);
const n0 = v => (typeof v === 'number' && isFinite(v)) ? v : 0;
const fmt = v => (v < 0 ? '−' : '') + '฿' + Math.abs(Math.round(v)).toLocaleString('en-US');
const fmtN = v => (v < 0 ? '−' : '') + Math.abs(Math.round(v)).toLocaleString('en-US');
const pct = v => (v != null && isFinite(v)) ? (v * 100).toFixed(1) + '%' : '—';
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const dO = s => { const [y, m, d] = s.split('-').map(Number); return new Date(Date.UTC(y, m - 1, d)); };
const dS = o => o.toISOString().slice(0, 10);
const addD = (s, n) => { const o = dO(s); o.setUTCDate(o.getUTCDate() + n); return dS(o); };
const daysIn = (y, m) => new Date(Date.UTC(y, m, 0)).getUTCDate();
const MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const MON_TH = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
const DOW = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], DOW_TH = ['อา.', 'จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.'];
const th = () => UI.lang === 'th';
const longD = s => { const o = dO(s); return th() ? `${DOW_TH[o.getUTCDay()]} ${o.getUTCDate()} ${MON_TH[o.getUTCMonth()]} ${o.getUTCFullYear() + 543}` : `${DOW[o.getUTCDay()]} ${o.getUTCDate()} ${MON[o.getUTCMonth()]} ${o.getUTCFullYear()}`; };
const shortD = s => { const o = dO(s); return `${o.getUTCDate()} ${MON[o.getUTCMonth()]}`; };
const monL = ym => { const [y, m] = ym.split('-').map(Number); return `${MON[m - 1]} ${y}`; };
const cn = c => th() ? c.th : c.en;
const initials = n => String(n || '?').split(/\s+/).map(x => x[0]).join('').slice(0, 2).toUpperCase();
const ROLE = { owner: 'Owner', manager: 'Manager', staff: 'Staff' };
const ST = { draft: 'Being filled in', submitted: 'Waiting for approval', approved: 'Approved', closed: 'Closed', missing: 'Nothing entered' };
const ST_TH = { draft: 'กำลังกรอก', submitted: 'รออนุมัติ', approved: 'อนุมัติแล้ว', closed: 'ร้านปิด', missing: 'ไม่มีข้อมูล' };
const APPN = () => esc(CFG?.app || 'MFD Books');
const MGR = () => CFG.manager, OWN = () => CFG.owner;
const PAYERS = () => Object.keys(CFG.paid).filter(k => CFG.paid[k].who); // MFD: one "Paid by" option per owner
const isOwnerPaid = k => k === 'owner' || !!(CFG.paid[k] || {}).owner;
const paidLabel = k => k === 'owner' && !PAYERS().length ? (th() ? `${OWN()} จ่ายให้` : `Paid by ${OWN()}`) : CFG.paid[k] ? (th() ? CFG.paid[k].th : CFG.paid[k].en) : k;
const paidWho = k => (CFG.paid[k] || {}).who || OWN();

/* ---------- API ---------- */
function csrf() { return document.querySelector('meta[name="csrf-token"]').content; }
function setCsrf(t) { if (t) document.querySelector('meta[name="csrf-token"]').content = t; }
async function api(method, url, body, form) {
  const opt = { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' } };
  if (form) opt.body = form; else if (body !== undefined) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
  let r;
  try { r = await fetch(url, opt); } catch (e) { throw new Error(th() ? 'ไม่มีอินเทอร์เน็ต ลองอีกครั้ง' : 'No connection. Check the internet and try again.'); }
  let j = {}; try { j = await r.json(); } catch (e) {}
  if ((r.status === 401 || r.status === 419) && !url.startsWith('/login')) { ME = null; UI.loginMsg = 'Your session ended. Sign in again.'; render(); throw new Error('Signed out'); }
  if (!r.ok) { const er = new Error(j.message && !j.errors ? j.message : (j.errors ? Object.values(j.errors)[0][0] : 'Something went wrong. Try again.')); er.status = r.status; throw er; }
  return j;
}
async function load() {
  const b = await api('GET', '/api/bootstrap');
  TODAY = b.today; CFG = b.config; ME = b.me; NIGHTS = b.nights || {}; PAY = b.payroll || null; PAYC = b.payCosts || []; ACT = b.activity || []; USERS = b.users || []; LASTCOUNT = b.lastCount ?? null; PREVCOUNT = b.prevCount ?? null; PENDING = b.pendingUpdates || 0;
  FIRST = b.firstDate || TODAY;
  INC = CFG.income; EXP = CFG.expenses.map(c => ({ ...c, g: c.group })); EXPK = Object.fromEntries(EXP.map(c => [c.k, c])); INCK = Object.fromEntries(INC.map(c => [c.k, c]));
  MONTHS = []; { let [y, m] = FIRST.slice(0, 7).split('-').map(Number); const [ty, tm] = TODAY.slice(0, 7).split('-').map(Number); while (y < ty || (y === ty && m <= tm)) { MONTHS.push(`${y}-${String(m).padStart(2, '0')}`); m++; if (m > 12) { m = 1; y++; } } }
  if (!UI.month || !MONTHS.includes(UI.month)) UI.month = TODAY.slice(0, 7);
  if (!UI.rep.from) { UI.rep.from = TODAY.slice(0, 8) + '01'; UI.rep.to = TODAY; }
  if (!UI.date) UI.date = TODAY;
}
async function reload() { await load(); render(); }

/* ---------- calculations (same as app/Support/Books.php) ---------- */
function dayCalc(d) {
  const sales = Object.values(d.inc || {}).reduce((a, b) => a + n0(b), 0); let pl = 0, capex = 0, till = 0;
  for (const l of d.exp || []) { const a = n0(l.amt), g = (EXPK[l.cat] || {}).g; if (g === 'capital') capex += a; else pl += a; if (l.paid === 'till') till += a; }
  const cashSales = sales - n0(d.qr) - n0(d.card) - n0(d.grab);
  const expected = d.float == null ? null : n0(d.float) + n0(d.topup) + cashSales - till - n0(d.banked);
  const variance = (expected == null || d.counted == null || d.counted === '') ? null : n0(d.counted) - expected;
  return { sales, pl, capex, till, cashSales, expected, variance, net: sales - pl };
}
const statusOf = date => { const d = NIGHTS[date]; if (d) return d.status; if (date >= FIRST && date < TODAY) return 'missing'; return 'empty'; };
function monthAgg(ym, upto) {
  const [y, m] = ym.split('-').map(Number), n = Math.min(daysIn(y, m), upto || 99);
  const a = { sales: 0, pl: 0, capex: 0, inc: {}, exp: {}, nights: 0, missing: [], pending: [], daily: [] };
  for (let i = 1; i <= n; i++) {
    const ds = `${ym}-${String(i).padStart(2, '0')}`, d = NIGHTS[ds], st = statusOf(ds);
    if (st === 'missing') a.missing.push(ds);
    if (!d || d.status === 'closed' || d.status === 'draft') { a.daily.push(null); continue; }
    // Only nights an owner has approved count in the figures.
    if (d.status === 'submitted') { a.pending.push(ds); a.daily.push(null); continue; }
    const c = dayCalc(d); a.sales += c.sales; a.pl += c.pl; a.capex += c.capex; if (c.sales > 0) a.nights++;
    for (const [k, v] of Object.entries(d.inc || {})) a.inc[k] = (a.inc[k] || 0) + n0(v);
    for (const l of d.exp) { const g = (EXPK[l.cat] || {}).g, k = g === 'advance' ? 'salaries' : g ? null : l.cat; if (k) a.exp[k] = (a.exp[k] || 0) + n0(l.amt); } // advances go on Salaries
    a.daily.push({ d: i, sales: c.sales, exp: c.pl });
  }
  // Approved payroll counts as salaries in the month the pay period ends.
  a.payroll = 0; for (const p of PAYC) if (p.end.startsWith(ym) && (!upto || +p.end.slice(8) <= upto)) a.payroll += p.cost;
  if (a.payroll) { a.pl += a.payroll; a.exp.salaries = (a.exp.salaries || 0) + a.payroll; }
  a.net = a.sales - a.pl; a.margin = a.sales ? a.net / a.sales : NaN; a.avg = a.nights ? a.sales / a.nights : 0; return a;
}
function payCalc(r) {
  const half = r.m / 2, daily = r.m * 12 / 365, gross = Math.max(0, half - n0(r.abs) * daily - n0(r.fine)) + n0(r.bonus); let left = gross;
  const rent = Math.min(n0(r.rent), left); left -= rent; const elec = Math.min(n0(r.elec), left); left -= elec; const adv = Math.min(n0(r.adv), left); left -= adv;
  return { half, daily, absDed: n0(r.abs) * daily, gross, rent, elec, adv, carry: n0(r.rent) + n0(r.elec) + n0(r.adv) - rent - elec - adv, pay: left };
}
/** A night's closing cash: the cash counted, or what should have been in the till if it wasn't counted. */
function closingOf(n) { if (n.counted != null && n.counted !== '') return n0(n.counted); const e = dayCalc(n).expected; return e == null ? null : Math.round(e * 100) / 100; }
/** The closing cash of the last night before `date`: tonight's opening float is that amount. */
function prevCount(date) {
  let best = null;
  for (const k of Object.keys(NIGHTS).filter(k => k < date).sort().reverse()) {
    const c = closingOf(NIGHTS[k]); if (c != null) { best = { date: k, amt: c, counted: NIGHTS[k].counted != null && NIGHTS[k].counted !== '' }; break; }
  }
  // Staff only have their own nights here; the server says what last night's closing cash was.
  if (date === TODAY && PREVCOUNT && (!best || PREVCOUNT.date > best.date)) best = PREVCOUNT;
  return best;
}
function newDay(date) {
  return { date, inc: {}, qr: null, card: null, grab: null, banked: null, topup: null, topupNote: '', float: prevCount(date)?.amt ?? (date === TODAY ? LASTCOUNT : null), counted: null, status: 'draft', by: ME.name, note: '',
    exp: [{ id: uid(), cat: 'staffcomm', amt: null, note: '', paid: 'till', receipt: null, auto: true }], _new: true };
}

/* ---------- autosave ---------- */
const SAVE = { timer: null, busy: false, again: false, state: 'saved', ver: 0, dirty: false };
function payload(d) { return { inc: d.inc, exp: d.exp.map(l => ({ id: l.id, cat: l.cat, amt: l.amt, paid: l.paid, note: l.note, auto: !!l.auto })), qr: d.qr, card: d.card, grab: d.grab, banked: d.banked, topup: d.topup, topupNote: d.topupNote, float: d.float, counted: d.counted, note: d.note }; }
function setSaveState(s) { SAVE.state = s; const e = document.getElementById('savestate'); if (e) e.textContent = s === 'saving' ? (th() ? 'กำลังบันทึก…' : 'Saving…') : s === 'error' ? (th() ? 'บันทึกไม่สำเร็จ' : 'Not saved, retrying…') : (th() ? 'บันทึกแล้ว ✓' : 'Saved ✓'); }
function queueSave() { SAVE.ver++; SAVE.dirty = true; setSaveState('saving'); clearTimeout(SAVE.timer); SAVE.timer = setTimeout(saveNow, 700); }
async function saveNow() {
  clearTimeout(SAVE.timer);
  const date = UI.date, d = NIGHTS[date]; if (!d) return;
  if (SAVE.busy) { SAVE.again = true; return SAVE.wait; }
  if (!SAVE.dirty) return;
  SAVE.busy = true; SAVE.dirty = false; const ver = SAVE.ver;
  SAVE.wait = (async () => {
    try {
      const r = await api('PUT', `/api/nights/${date}`, payload(d));
      const cur = NIGHTS[date];
      if (cur && SAVE.ver === ver) NIGHTS[date] = r.night;
      else if (cur) { const rec = Object.fromEntries(r.night.exp.map(l => [l.id, l.receipt])); cur.exp.forEach(l => { if (l.id in rec && typeof rec[l.id] === 'string') l.receipt = rec[l.id]; }); delete cur._new; }
      setSaveState('saved');
    } catch (e) { if (e.message !== 'Signed out') { toast(e.message); if (e.status === 409 || e.status === 403 || e.status === 422) { setSaveState('saved'); await reload(); } else { SAVE.dirty = true; setSaveState('error'); SAVE.timer = setTimeout(saveNow, 4000); } } }
    finally { SAVE.busy = false; if (SAVE.again) { SAVE.again = false; SAVE.dirty = true; await saveNow(); } }
  })();
  return SAVE.wait;
}

/* ---------- icons ---------- */
const I = {
  dash: '<path d="M4 4h7v7H4zM13 4h7v4h-7zM13 10h7v10h-7zM4 13h7v7H4z"/>', night: '<path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>',
  cal: '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
  team: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5M16 4.5a3.5 3.5 0 0 1 0 7M18.5 14.8c1.6.8 2.6 2.5 3 5.2"/>',
  rep: '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 13h7M9 17h5"/>', users: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4.4 4.2-6.5 8-6.5s7 2.1 8 6.5"/>',
  list: '<path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/>', up: '<path d="M4 17l6-6 4 4 6-7"/><path d="M15 8h5v5"/>', down: '<path d="M4 7l6 6 4-4 6 7"/><path d="M15 16h5v-5"/>',
  rcpt: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>', chart: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
  cash: '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>', box: '<path d="M3 7l9-4 9 4v10l-9 4-9-4z"/><path d="M3 7l9 4 9-4M12 11v10"/>',
  plus: '<path d="M12 5v14M5 12h14"/>', check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>', wallet: '<path d="M4 7h14a2 2 0 0 1 2 2v9H6a2 2 0 0 1-2-2z"/><path d="M4 7l11-3v3M16 13h2"/>',
  out: '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/>', dl: '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>', print: '<path d="M7 9V3h10v6M7 17H4v-7h16v7h-3M7 14h10v7H7z"/>', share: '<path d="M12 15V3M7 8l5-5 5 5M5 12v8h14v-8"/>', upl: '<path d="M12 20V9M7 14l5-5 5 5M5 4h14"/>', key: '<circle cx="8" cy="14" r="4"/><path d="M11 11l9-9M16 6l3 3"/>'
};
const ic = (k, s = 20) => `<svg width="${s}" height="${s}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${I[k]}</svg>`;
const pill = st => `<span class="pill p-${st}">${th() ? ST_TH[st] : ST[st]}</span>`;
const REPORTS = {
  daily: ['Daily summary', 'One row per night: sales, payments, costs, profit and cash count.', 'cal'],
  sales: ['Sales by category', 'Sales split by food, bar, staff commissions and other income.', 'up'],
  expenses: ['Expenses list', 'Every payment: category, amount, how it was paid, note and receipt.', 'rcpt'],
  payments: ['Payments collected', 'Totals taken by QR / PromptPay, card, Grab and cash for any dates, with each night listed.', 'wallet'],
  pl: ['Income & expenditure', 'Every income and cost line by month, with totals, profit and running profit.', 'chart'],
  cash: ['Cash counts', 'Opening float, expected cash, counted cash and any shortfall.', 'cash'],
  payroll: ['Payroll', 'The current pay period: gross, deductions and net pay per person.', 'team'],
  all: ['Everything', 'A full export of every night and every line, for a backup or the accountant.', 'box']
};

/* ---------- shell ---------- */
function navItems() {
  if (!ME) return [];
  if (ME.role === 'staff') return [['night', th() ? 'คืนนี้' : 'Tonight', 'night'], ['mine', th() ? 'รายการของฉัน' : 'My entries', 'list']];
  const pend = Object.values(NIGHTS).filter(d => d.status === 'submitted').length;
  // Managers only do daily input: no Dashboard (profit), Payroll or reports.
  if (ME.role !== 'owner') return [['entries', 'Daily entries', 'cal']];
  const items = [['dash', 'Dashboard', 'dash'], ['entries', 'Daily entries', 'cal', pend], ['payroll', 'Payroll', 'team']];
  items.push(['ie', 'Income & expenditure', 'chart', 0, 'I&E'], ['reports', 'Reports', 'rep'], ['import', 'Import', 'upl'], ['users', 'Users', 'users']);
  return items;
}
const OWNER_ONLY = ['dash', 'payroll', 'ie', 'reports', 'import', 'users'];
const homeView = () => ME.role === 'staff' ? 'night' : ME.role === 'owner' ? 'dash' : 'entries';
const isOwner = () => ME && ME.role === 'owner';
function render() {
  const root = document.getElementById('app'); document.documentElement.lang = UI.lang;
  if (ME && !isOwner() && OWNER_ONLY.includes(UI.view)) UI.view = homeView();
  if (!ME) { root.innerHTML = vLogin(); setTimeout(() => document.getElementById('lu')?.focus(), 0); return; }
  const items = navItems(); if (!items.some(i => i[0] === UI.view) && UI.view !== 'entry') UI.view = items[0][0];
  const V = { ie: vIE, dash: vDash, entries: vEntries, entry: vEntry, payroll: vPayroll, reports: vReports, import: vImport, users: vUsers, night: vNight, mine: vMine }[UI.view];
  const [title, sub, body] = V();
  const cur = v => UI.view === v || (UI.view === 'entry' && v === (ME.role === 'staff' ? 'mine' : 'entries'));
  const menu = items.map(([v, l, i, b]) => `<button data-act="go" data-v="${v}" ${cur(v) ? 'aria-current="page"' : ''}>${ic(i)}<span>${l}</span>${b ? `<span class="badge">${b}</span>` : ''}</button>`).join('');
  const langSeg = `<div class="seg" role="group" aria-label="Language"><button data-act="lang" data-v="en" aria-pressed="${UI.lang === 'en'}">EN</button><button data-act="lang" data-v="th" aria-pressed="${UI.lang === 'th'}">ไทย</button></div>`;
  root.innerHTML = `<div class="outer"><div class="frame">
    <aside class="side"><div class="logo"><span class="m"><i></i><i></i><i></i><i></i></span>${APPN()}</div>
      <nav class="menu" aria-label="Sections">${menu}</nav>
      <div class="who-card"><small>${th() ? 'เข้าสู่ระบบโดย' : 'Signed in as'}</small><b>${esc(ME.name)} · ${ROLE[ME.role]}</b>
        <div class="row" style="gap:6px"><button class="btn sm" data-act="logout">${ic('out', 16)} ${th() ? 'ออกจากระบบ' : 'Sign out'}</button><button class="btn sm ghost" style="color:var(--brand-ink)" data-act="mypw" title="Change password">${ic('key', 16)}</button></div></div></aside>
    <div class="main">
      <div class="mtop"><div class="logo"><span class="m"><i></i><i></i><i></i><i></i></span>${APPN()}</div><button class="btn sm ghost" data-act="mypw" aria-label="Change password">${ic('key', 16)}</button><button class="btn sm" data-act="logout">${th() ? 'ออก' : 'Sign out'}</button></div>
      <header class="top"><h1>${title}${sub ? `<span class="sub">${sub}</span>` : ''}</h1>${langSeg}<div class="me"><span class="av">${initials(ME.name)}</span><span class="nm">${esc(ME.name)}</span></div></header>
      <main class="content">${PENDING && ME.role === 'owner' ? `<div class="banner b-warn row between"><span><b>A database update is ready.</b> A new version of the app was uploaded. Apply it so everything works.</span><button class="btn sm pri" data-act="sysupdate">Apply update</button></div>` : ''}${body}</main></div></div></div>
    <nav class="bnav" aria-label="Sections">${items.filter(x => x[0] !== 'import').map(([v, l, i, , sl]) => `<button data-act="go" data-v="${v}" ${cur(v) ? 'aria-current="page"' : ''}>${ic(i)}<span>${sl || l}</span></button>`).join('')}</nav>`;
  if (UI.view === 'dash') drawCash();
  if (UI.view === 'ie') drawRun();
  if (UI.view === 'reports') loadPreview();
}
function toast(m) { const e = document.getElementById('toast'); e.textContent = m; e.hidden = false; clearTimeout(toast.t); toast.t = setTimeout(() => e.hidden = true, 3200); }
function modal(html) { const m = document.getElementById('modal'); m.innerHTML = `<div class="modal-bg" data-act="mclose"><div class="modal" role="dialog" aria-modal="true">${html}</div></div>`; m.hidden = false; }
function closeModal() { const m = document.getElementById('modal'); m.hidden = true; m.innerHTML = ''; }
function confirmModal(title, text, label, fn) {
  modal(`<h3>${title}</h3><p class="muted" style="margin:0">${text}</p><div class="row" style="justify-content:flex-end"><button class="btn ghost" data-act="mclose">Cancel</button><button class="btn pri" id="cok">${label}</button></div>`);
  document.getElementById('cok').onclick = async () => { closeModal(); try { await fn(); } catch (e) { toast(e.message); } };
}
async function act(fn) { try { await fn(); } catch (e) { if (e.message !== 'Signed out') toast(e.message); } }

/* ---------- login ---------- */
function vLogin() {
  return `<div class="login"><div class="lbox">
    <div class="lbrand"><div class="logo"><span class="m"><i></i><i></i><i></i><i></i></span>${APPN()}</div>
      <h2>The nightly books for ${esc(CFG ? CFG.business : '')}.</h2><p>Staff close the night in a few minutes. The owner sees every baht, approves pay and downloads any report, from anywhere.</p></div>
    <form class="lform" id="loginForm" autocomplete="on">
      <div><h1>Sign in</h1><p class="muted" style="margin:6px 0 0">Everyone uses the same screen. You’ll see the parts that are yours.</p></div>
      <label class="f" for="lu">Username<input type="text" id="lu" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="Your username" required></label>
      <label class="f" for="lp">Password<span class="pw"><input type="password" id="lp" name="password" autocomplete="current-password" placeholder="Your password" required><button type="button" data-act="showpw">Show</button></span></label>
      <label class="remember"><input type="checkbox" id="lrem"> <span>Keep me signed in for 30 days<br><span class="muted xs">Only on your own phone or computer, not a shared one.</span></span></label>
      <div class="err" id="lerr" role="alert">${esc(UI.loginMsg)}</div>
      <button class="btn pri" type="submit" id="lbtn" style="padding:12px">Sign in</button>
      <p class="muted small" style="margin:0">Forgot your password? Ask ${esc(CFG ? CFG.owner : 'the owner')} to reset it.</p>
    </form></div></div>`;
}
async function doLogin() {
  const u = document.getElementById('lu').value.trim(), p = document.getElementById('lp').value, rem = document.getElementById('lrem').checked, el = document.getElementById('lerr'), btn = document.getElementById('lbtn');
  if (!u || !p) { el.textContent = 'Enter your username and password.'; return; }
  btn.disabled = true; btn.textContent = 'Signing in…';
  try {
    const r = await api('POST', '/login', { username: u, password: p, remember: rem }); setCsrf(r.csrf); UI.loginMsg = '';
    await load(); UI.view = homeView(); UI.date = TODAY; render(); toast(`Welcome, ${ME.name}`);
  } catch (e) { el.textContent = e.message; btn.disabled = false; btn.textContent = 'Sign in'; document.getElementById('lp').select(); }
}

/* ---------- dashboard ---------- */
function vDash() {
  const ym = UI.month, i = MONTHS.indexOf(ym), a = monthAgg(ym), part = ym === TODAY.slice(0, 7), upto = part ? +TODAY.slice(8) : null, p = i > 0 ? monthAgg(MONTHS[i - 1], upto) : null;
  const vs = p ? `vs ${part ? '1–' + upto + ' ' : ''}${MON[+MONTHS[i - 1].slice(5) - 1]}` : '';
  const dl = (c, pv, good = true) => { if (!p || !pv || !isFinite(c) || !isFinite(pv)) return ''; const d = (c / pv - 1) * 100, up = d >= 0; return `<span class="delta ${(up === good) ? 'd-up' : 'd-down'}">${up ? '↗' : '↘'} ${Math.abs(d).toFixed(1)}%</span>`; };
  const pend = Object.keys(NIGHTS).filter(k => NIGHTS[k].status === 'submitted').sort();
  const noR = []; for (const [k, d] of Object.entries(NIGHTS)) if (d.status !== 'approved') for (const l of d.exp) if (l.receipt === false && n0(l.amt) >= CFG.receiptFlag) noR.push(k);
  // What the bar owes each owner for bills they paid themselves: this month, and in all.
  const owedBy = {}, owedAll = {};
  for (const [k, d] of Object.entries(NIGHTS)) for (const l of d.exp) if (isOwnerPaid(l.paid) && n0(l.amt)) {
    owedAll[l.paid] = (owedAll[l.paid] || 0) + n0(l.amt); if (k.startsWith(ym)) owedBy[l.paid] = (owedBy[l.paid] || 0) + n0(l.amt);
  }
  const owed = Object.values(owedAll).reduce((s, v) => s + v, 0);
  const owedKeys = PAYERS().length ? [...PAYERS(), ...(owedAll.owner ? ['owner'] : [])] : ['owner'];
  const attn = [];
  if (pend.length) attn.push(`<button data-act="go" data-v="entries"><span class="dot" style="background:var(--warn-soft);color:var(--warn)">${pend.length}</span><span><b>Waiting for your approval</b><span class="t">Not in the figures until approved · ${pend.map(shortD).join(', ')}</span></span></button>`);
  if (a.missing.length) attn.push(`<button data-act="go" data-v="entries"><span class="dot" style="background:var(--crit-soft);color:var(--crit)">${a.missing.length}</span><span><b>Nights with nothing entered</b><span class="t">${a.missing.slice(0, 12).map(shortD).join(', ')}${a.missing.length > 12 ? '…' : ''}</span></span></button>`);
  if (noR.length) attn.push(`<button data-act="go" data-v="entries"><span class="dot" style="background:var(--warn-soft);color:var(--warn)">${noR.length}</span><span><b>Expenses over ฿${CFG.receiptFlag} without a receipt</b><span class="t">${[...new Set(noR)].map(shortD).join(', ')}</span></span></button>`);
  if (!attn.length) attn.push(`<div class="banner b-good">All caught up.</div>`);
  const costs = Object.entries(a.exp).sort((x, y) => y[1] - x[1]); const top = costs.slice(0, 5); const rest = costs.slice(5).reduce((s, x) => s + x[1], 0); if (rest) top.push(['__o', rest]);
  const margin = isFinite(a.margin) ? Math.max(0, a.margin) : 0, R = 58, C = 2 * Math.PI * R;
  const recent = Object.keys(NIGHTS).filter(k => k.startsWith(ym)).sort().reverse().slice(0, 6);
  const quick = [['entries', 'Review', 'check'], ['reports', 'Reports', 'dl'], ['adduser', 'Add user', 'plus'], ['payroll', 'Payroll', 'team']].filter(q => ME.role === 'owner' || !['reports', 'adduser'].includes(q[0]));
  const body = `
  ${monthPick(ym)}
  <div class="dash">
    <div class="col">
      <div class="hero"><div class="logo"><span class="m"><i></i><i></i><i></i><i></i></span>${esc(CFG.business)}</div>
        <div><small>Profit · ${monL(ym)}${part ? ' so far' : ''}</small><div class="big tn">${fmt(a.net)}</div></div>
        <div class="foot"><span>${a.nights} nights open</span><span>${fmt(Math.round(margin * 100))} kept per ฿100 sold</span></div>
        ${ME.role === 'owner' ? (() => { const Y = ytd(ym.slice(0, 4), ym); return `<button class="ytd" data-act="ieyear" data-v="${ym.slice(0, 4)}"><span>Year to date · ${ym.slice(0, 4)}</span><b class="tn">${fmt(Y.net)} profit</b><span class="ytd-s">${fmt(Y.sales)} income · ${fmt(Y.pl)} spent ›</span></button>`; })() : ''}</div>
      <div class="quick" style="grid-template-columns:repeat(${quick.length},1fr)">${quick.map(([v, l, i]) => `<button data-act="${v === 'adduser' ? 'adduser' : 'go'}" data-v="${v}"><span class="ic">${ic(i, 18)}</span>${l}</button>`).join('')}</div>
      <section class="card"><div class="card-h"><h2>Needs attention</h2></div><div class="attn">${attn.join('')}</div></section>
      ${PAYERS().length ? `<section class="card"><div class="card-h"><div><h2>Owed to the owners</h2><div class="muted small">Bills each owner paid themselves</div></div></div>
        <table class="owed"><thead><tr><th></th><th class="n">${monL(ym)}</th><th class="n">All time</th></tr></thead><tbody>${owedKeys.map(k => `<tr><td>${esc(k === 'owner' ? 'Paid by owner (old)' : paidWho(k))}</td><td class="n tn">${fmt(owedBy[k] || 0)}</td><td class="n tn">${fmt(owedAll[k] || 0)}</td></tr>`).join('')}
        <tr class="tot"><td>Total</td><td class="n tn">${fmt(owedKeys.reduce((s, k) => s + (owedBy[k] || 0), 0))}</td><td class="n tn">${fmt(owed)}</td></tr></tbody></table></section>`
      : `<section class="card"><div class="card-h"><h2>Owed to ${esc(OWN())}</h2><span class="pill p-info">Bills ${esc(OWN())} paid</span></div><div style="font-size:24px;font-weight:700" class="tn">${fmt(owed)}</div><p class="muted small" style="margin:4px 0 0">Expenses marked as “Paid by ${esc(OWN())}”.</p></section>`}
      ${ME.role === 'owner' ? (() => { const f = ym + '-01', nx = dO(f); nx.setUTCMonth(nx.getUTCMonth() + 1); const to = part ? TODAY : addD(dS(nx), -1); const t = payTotals(f, to); return `<section class="card"><div class="card-h"><div><h2>Payments collected</h2><div class="muted small">${monL(ym)}${part ? ' so far' : ''}</div></div><button class="btn sm" data-act="paysum" data-f="${f}" data-t="${to}">Details</button></div>${payTiles(t, true)}</section>`; })() : ''}
    </div>
    <div class="col">
      <div class="kpis">
        <div class="card kpi"><div class="head"><span class="ic">${ic('up', 18)}</span>${dl(a.sales, p?.sales)}</div><div class="v tn">${fmt(a.sales)}</div><div class="l">Total sales <span class="xs">${vs}</span></div></div>
        <div class="card kpi"><div class="head"><span class="ic">${ic('down', 18)}</span>${dl(a.pl, p?.pl, false)}</div><div class="v tn">${fmt(a.pl)}</div><div class="l">Total costs <span class="xs">${vs}</span></div></div>
        <div class="card kpi"><div class="head"><span class="ic">${ic('wallet', 18)}</span>${dl(a.avg, p?.avg)}</div><div class="v tn">${fmt(a.avg)}</div><div class="l">Average night <span class="xs">${vs}</span></div></div>
      </div>
      <section class="card"><div class="card-h"><div><h2>Sales and costs</h2><div class="muted small">Every month</div></div><div class="legend"><span><i style="background:var(--s1)"></i>Sales</span><span><i style="background:var(--s2)"></i>Costs</span></div></div>
        <div class="chart" id="cash"></div>
        <details style="margin-top:6px"><summary class="small" style="cursor:pointer;color:var(--s1);font-weight:600">Show as table</summary><div class="tbl"><table><thead><tr><th>Month</th><th class="n">Sales</th><th class="n">Costs</th><th class="n">Profit</th></tr></thead><tbody>${MONTHS.map(m => { const x = monthAgg(m); return `<tr><td>${monL(m)}</td><td class="n">${fmtN(x.sales)}</td><td class="n">${fmtN(x.pl)}</td><td class="n">${fmtN(x.net)}</td></tr>`; }).join('')}</tbody></table></div></details></section>
      <section class="card"><div class="card-h"><h2>Recent nights</h2><button class="btn sm" data-act="go" data-v="entries">See all</button></div>
        ${recent.length ? `<div class="tbl"><table><thead><tr><th>Night</th><th>Entered by</th><th class="n">Sales</th><th class="n">Costs</th><th>Status</th></tr></thead><tbody>
        ${recent.map(k => { const d = NIGHTS[k], c = dayCalc(d); return `<tr class="click" data-act="open" data-v="${k}"><td><b>${shortD(k)}</b><span class="s2">${DOW[dO(k).getUTCDay()]}</span></td><td>${esc(d.by || '')}</td><td class="n">${fmtN(c.sales)}</td><td class="n">${fmtN(c.pl)}</td><td>${pill(d.status)}</td></tr>`; }).join('')}</tbody></table></div>` : '<p class="muted">No nights entered this month yet.</p>'}</section>
    </div>
    <div class="col c3">
      <section class="card"><div class="card-h"><h2>Where the money goes</h2><span class="muted small">${monL(ym)}</span></div>
        <div class="ring-wrap"><svg width="168" height="168" viewBox="0 0 168 168" aria-hidden="true"><circle cx="84" cy="84" r="${R}" fill="none" stroke="var(--s2)" stroke-width="20"/><circle cx="84" cy="84" r="${R}" fill="none" stroke="var(--s1)" stroke-width="20" stroke-dasharray="${(margin * C).toFixed(1)} ${C.toFixed(1)}" transform="rotate(-90 84 84)"/></svg>
          <div class="c"><small>Profit kept</small><b class="tn">${pct(a.margin)}</b><small>of sales</small></div></div>
        <div class="legend" style="justify-content:center;margin-bottom:14px"><span><i style="background:var(--s1)"></i>Profit ${fmt(a.net)}</span><span><i style="background:var(--s2)"></i>Costs ${fmt(a.pl)}</span></div>
        <div class="costs">${top.map(([k, v]) => `<div class="r"><span class="pct tn">${a.pl ? Math.round(v / a.pl * 100) : 0}%</span><span>${k === '__o' ? 'Everything else' : esc(EXPK[k]?.en || k)}</span><span class="tn">${fmt(v)}</span></div>`).join('')}</div></section>
      <section class="card"><div class="card-h"><h2>Recent activity</h2></div><div class="feed">${ACT.slice(0, 7).map(x => `<div class="it"><span class="av sm">${initials(x.who)}</span><div><p><b>${esc(x.who)}</b> ${esc(x.text)}</p><small>${shortD(x.t.slice(0, 10))} · ${x.t.slice(11)}</small></div></div>`).join('') || '<p class="muted small">Nothing yet.</p>'}</div></section>
    </div>
  </div>`;
  return [ME.role === 'owner' ? `Hello, ${esc(ME.name)}` : 'Dashboard', `${monL(ym)}${part ? ' so far' : ''}`, body];
}
function niceMax(v) { if (v <= 0) return 1000; const p = Math.pow(10, Math.floor(Math.log10(v))), f = v / p; return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10) * p; }
function drawCash() {
  const el = document.getElementById('cash'); if (!el) return; const data = MONTHS.slice(-12).map(m => ({ m, ...monthAgg(m) }));
  const W = Math.max(300, el.clientWidth || 600), H = 240, P = { l: 46, r: 6, t: 12, b: 26 }, iw = W - P.l - P.r, ih = H - P.t - P.b;
  const mx = niceMax(Math.max(1, ...data.map(d => Math.max(d.sales, d.pl)))), mid = P.t + ih / 2, sc = v => v / mx * (ih / 2);
  const bw = iw / data.length, barW = Math.min(34, bw * 0.48); let g = '', bars = '', hits = '';
  for (const v of [mx, mx / 2, 0, -mx / 2, -mx]) { const y = mid - sc(v); g += `<line x1="${P.l}" x2="${W - P.r}" y1="${y}" y2="${y}" stroke="${v === 0 ? '#C9D2C6' : '#EDF1EA'}" stroke-width="1"/><text x="${P.l - 8}" y="${y + 3.5}" text-anchor="end">${v === 0 ? '0' : (v < 0 ? '−' : '') + Math.abs(v / 1000) + 'k'}</text>`; }
  data.forEach((d, i) => {
    const cx = P.l + bw * i + bw / 2, x = cx - barW / 2, hs = sc(d.sales), hc = sc(d.pl), r = Math.min(6, barW / 2, hs, hc || 6), sel = d.m === UI.month;
    if (hs > 0) bars += `<path d="M${x},${mid - 1} L${x},${mid - hs + r} Q${x},${mid - hs} ${x + r},${mid - hs} L${x + barW - r},${mid - hs} Q${x + barW},${mid - hs} ${x + barW},${mid - hs + r} L${x + barW},${mid - 1} Z" fill="var(--s1)" opacity="${sel ? 1 : .82}"/>`;
    if (hc > 0) bars += `<path d="M${x},${mid + 1} L${x},${mid + hc - r} Q${x},${mid + hc} ${x + r},${mid + hc} L${x + barW - r},${mid + hc} Q${x + barW},${mid + hc} ${x + barW},${mid + hc - r} L${x + barW},${mid + 1} Z" fill="var(--s2)" opacity="${sel ? 1 : .82}"/>`;
    g += `<text x="${cx}" y="${H - 6}" text-anchor="middle" style="font-weight:${sel ? 700 : 400};fill:${sel ? 'var(--ink)' : 'var(--muted)'}">${MON[+d.m.slice(5) - 1]}</text>`;
    hits += `<rect x="${P.l + bw * i}" y="${P.t}" width="${bw}" height="${ih}" fill="transparent" data-i="${i}" style="cursor:pointer"/>`;
  });
  el.innerHTML = `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Monthly sales above the line and costs below">${g}${bars}<g id="hl"></g>${hits}</svg><div class="tip" id="tip" hidden></div>`;
  const svg = el.querySelector('svg'), tip = el.querySelector('#tip'), hl = el.querySelector('#hl');
  svg.addEventListener('pointermove', e => { const t = e.target.closest('rect[data-i]'); if (!t) return; const i = +t.dataset.i, d = data[i];
    tip.hidden = false; tip.innerHTML = `<b>${monL(d.m)}</b><div class="r"><span>Sales</span><span>${fmt(d.sales)}</span></div><div class="r"><span>Costs</span><span>${fmt(d.pl)}</span></div><div class="r"><span>Profit</span><b>${fmt(d.net)}</b></div>`;
    hl.innerHTML = `<rect x="${P.l + bw * i + 4}" y="${P.t}" width="${bw - 8}" height="${ih}" rx="10" fill="rgba(14,122,74,.06)"/>`;
    const s = el.clientWidth / W, px = (P.l + bw * i + bw / 2) * s, tw = tip.offsetWidth || 160; tip.style.left = Math.min(Math.max(0, px - tw / 2), el.clientWidth - tw) + 'px'; tip.style.top = '-8px'; tip.style.transform = 'translateY(-100%)'; });
  svg.addEventListener('pointerleave', () => { tip.hidden = true; hl.innerHTML = ''; });
  svg.addEventListener('click', e => { const t = e.target.closest('rect[data-i]'); if (t) { UI.month = data[+t.dataset.i].m; render(); } });
}

/* ---------- income & expenditure (year to date) ---------- */
function ytdMonths(Y, upto) { const out = []; for (let i = 1; i <= 12; i++) { const m = `${Y}-${String(i).padStart(2, '0')}`; if (m > upto) break; out.push(m); } return out; }
function ytd(Y, uptoM, uptoDay) {
  const t = { sales: 0, pl: 0, net: 0 };
  for (const m of ytdMonths(Y, uptoM)) { const a = monthAgg(m, m === uptoM ? uptoDay : undefined); t.sales += a.sales; t.pl += a.pl; }
  t.net = t.sales - t.pl; return t;
}
function vIE() {
  const cy = TODAY.slice(0, 4), fy = FIRST.slice(0, 4), Y = String(Math.min(Math.max(+(UI.ieYear || cy), +fy), +cy)), cur = Y === cy;
  const fm = FIRST.slice(0, 7), months = ytdMonths(Y, cur ? TODAY.slice(0, 7) : `${Y}-12`).filter((m, i, l) => m >= fm || i === l.length - 1), A = months.map(m => monthAgg(m));
  const has = (a) => a.sales || a.pl;
  const sum = f => A.reduce((s, a) => s + f(a), 0), T = { sales: sum(a => a.sales), pl: sum(a => a.pl) }; T.net = T.sales - T.pl;
  // Same point last year, for comparison.
  const ly = String(+Y - 1), lyT = +ly >= +fy ? ytd(ly, `${ly}-${months[months.length - 1].slice(5)}`, cur ? +TODAY.slice(8) : undefined) : null;
  const dl = (c, p, good = true) => { if (!lyT || !p) return ''; const d = (c / p - 1) * 100, up = d >= 0; return `<span class="delta ${(up === good) ? 'd-up' : 'd-down'}">${up ? '↗' : '↘'} ${Math.abs(d).toFixed(0)}% vs ${ly}</span>`; };
  const cell = v => `<td class="n">${v ? fmtN(v) : '<span class="muted">—</span>'}</td>`;
  const line = (label, f, cls = '') => { const v = A.map(f), tot = v.reduce((s, x) => s + x, 0); return `<tr class="${cls}"><th scope="row">${label}</th>${v.map((x, i) => has(A[i]) || x ? cell(x) : cell(0)).join('')}<td class="n tot">${fmtN(tot)}</td></tr>`; };
  const incK = INC.filter(c => A.some(a => a.inc[c.k])), expK = EXP.filter(c => !c.g && A.some(a => a.exp[c.k]))
    .sort((a, b) => (a.k === 'othercost') - (b.k === 'othercost') || a.en.localeCompare(b.en)); // A to Z, Other costs last
  let run = 0; const runV = A.map(a => (run += a.net));
  const rows = [
    `<tr class="sec"><th colspan="${months.length + 2}">Income</th></tr>`,
    ...incK.map(c => line(esc(c.en), a => a.inc[c.k] || 0)),
    line('Total income', a => a.sales, 'sum'),
    `<tr class="sec"><th colspan="${months.length + 2}">Expenditure</th></tr>`,
    ...expK.map(c => line(c.k === 'salaries' ? 'Salaries <span class="muted xs">incl. payroll and advances</span>' : esc(c.en), a => a.exp[c.k] || 0)),
    line('Total expenditure', a => a.pl, 'sum'),
    line('Profit', a => a.net, 'sum prof'),
    `<tr class="run"><th scope="row">Running profit</th>${runV.map((v, i) => has(A[i]) ? `<td class="n ${v < 0 ? 'neg' : ''}">${fmtN(v)}</td>` : cell(0)).join('')}<td class="n tot ${run < 0 ? 'neg' : ''}">${fmtN(run)}</td></tr>`,
    `<tr class="mg"><th scope="row">Margin</th>${A.map(a => `<td class="n">${a.sales ? (a.net / a.sales * 100).toFixed(0) + '%' : '—'}</td>`).join('')}<td class="n tot">${T.sales ? (T.net / T.sales * 100).toFixed(0) + '%' : '—'}</td></tr>`];
  const yb = (y, ch, lab) => `<button class="iconbtn mp-nav" data-act="ieyear" data-v="${y}" aria-label="${lab}"${+y < +fy || +y > +cy ? ' disabled' : ''}>${ch}</button>`;
  const to = cur ? TODAY : `${Y}-12-31`, range = `${MON[+months[0].slice(5) - 1]}–${MON[+months[months.length - 1].slice(5) - 1]} ${Y}`;
  const body = `<div class="ent-top"><div class="mpick">${yb(+Y - 1, '‹', 'Previous year')}<span class="mp-btn" style="min-width:0;cursor:default">${Y}</span>${yb(+Y + 1, '›', 'Next year')}${cur ? '' : `<button class="btn sm ghost" data-act="ieyear" data-v="${cy}">This year</button>`}</div>
      <span class="row" style="gap:8px"><a class="btn pri" href="/reports/pl.xlsx?from=${months[0]}-01&to=${to}" download>${ic('dl', 17)} Download Excel</a><a class="btn" style="color:var(--ink);text-decoration:none" href="/reports/pl.csv?from=${months[0]}-01&to=${to}" download>CSV</a></span></div>
    <div class="kpis">
      <div class="card kpi"><div class="head"><span class="ic">${ic('up', 18)}</span>${dl(T.sales, lyT && lyT.sales)}</div><div class="v tn">${fmt(T.sales)}</div><div class="l">Income · ${range}</div></div>
      <div class="card kpi"><div class="head"><span class="ic">${ic('down', 18)}</span>${dl(T.pl, lyT && lyT.pl, false)}</div><div class="v tn">${fmt(T.pl)}</div><div class="l">Expenditure · ${range}</div></div>
      <div class="card kpi"><div class="head"><span class="ic">${ic('wallet', 18)}</span>${dl(T.net, lyT && lyT.net > 0 ? lyT.net : 0)}</div><div class="v tn ${T.net < 0 ? 'neg' : ''}">${fmt(T.net)}</div><div class="l">Profit so far · ${T.sales ? Math.round(T.net / T.sales * 100) + '% of income' : range}</div></div>
    </div>
    <section class="card"><div class="card-h"><h2>Running profit</h2><span class="muted small"><span class="lg lg-bar"></span>Each month <span class="lg lg-line"></span>Total so far</span></div><div class="chart" id="run"></div></section>
    <section class="card"><div class="card-h"><h2>Income &amp; expenditure</h2><span class="muted small">${range}</span></div>
      <div class="tbl ie-t"><table><thead><tr><th>Line</th>${months.map(m => `<th class="n"><button class="lnk" data-act="iemonth" data-v="${m}">${MON[+m.slice(5) - 1]}</button></th>`).join('')}<th class="n tot">Year to date</th></tr></thead><tbody>${rows.join('')}</tbody></table></div>
      <p class="muted small" style="margin:12px 0 0">Approved nights only. Salaries include staff advances on the day they are paid, and each approved pay period from Payroll (less the advances it takes back) in the month it ends. Refurbishment is not a running cost, so it is left out. Tap a month to open it on the Dashboard.</p></section>`;
  UI._ieRun = { months, A, runV, Y };
  return ['Income & expenditure', `Year to date, ${range}`, body];
}
function drawRun() {
  const el = document.getElementById('run'), D = UI._ieRun; if (!el || !D) return;
  const n = 12, W = Math.max(300, el.clientWidth || 600), H = 220, P = { l: 52, r: 8, t: 14, b: 26 }, iw = W - P.l - P.r, ih = H - P.t - P.b;
  const vals = [...D.A.map(a => a.net), ...D.runV, 0], hi = Math.max(...vals), lo = Math.min(...vals), mx = niceMax(Math.max(hi, -lo, 1));
  const top = hi > 0 ? mx : 0, bot = lo < 0 ? -niceMax(-lo) : 0, sc = v => P.t + (top - v) / (top - bot || 1) * ih, bw = iw / n;
  let g = ''; const ticks = [top, (top + bot) / 2, bot]; if (top > 0 && bot < 0) ticks.splice(1, 1, 0);
  for (const v of ticks) { const y = sc(v); g += `<line x1="${P.l}" x2="${W - P.r}" y1="${y}" y2="${y}" stroke="${v === 0 ? '#C9D2C6' : '#EDF1EA'}"/><text x="${P.l - 8}" y="${y + 3.5}" text-anchor="end">${v === 0 ? '0' : (v < 0 ? '−' : '') + Math.round(Math.abs(v) / 1000) + 'k'}</text>`; }
  let bars = '', pts = [];
  const slot = {}, short = W < 520; D.months.forEach((m, k) => { slot[+m.slice(5) - 1] = k; });
  for (let i = 0; i < n; i++) { const cx = P.l + bw * i + bw / 2, k = slot[i]; g += `<text x="${cx}" y="${H - 6}" text-anchor="middle" style="fill:${k !== undefined ? 'var(--muted)' : 'var(--faint)'}">${short ? MON[i][0] : MON[i]}</text>`;
    if (k === undefined) continue; const v = D.A[k].net, y0 = sc(0), y1 = sc(v), w = Math.min(26, bw * .5);
    bars += `<rect x="${cx - w / 2}" y="${Math.min(y0, y1)}" width="${w}" height="${Math.max(1, Math.abs(y1 - y0))}" rx="4" fill="${v < 0 ? 'var(--crit)' : 'var(--s2)'}" opacity=".85"><title>${MON[i]}: ${fmt(v)}</title></rect>`;
    pts.push([cx, sc(D.runV[k]), D.runV[k]]); }
  const path = pts.map((p, i) => `${i ? 'L' : 'M'}${p[0]},${p[1]}`).join(' ');
  const dots = pts.map(p => `<circle cx="${p[0]}" cy="${p[1]}" r="4" fill="var(--surface)" stroke="var(--s1)" stroke-width="2.5"><title>${fmt(p[2])} so far</title></circle>`).join('');
  const last = pts[pts.length - 1], lab = last ? `<text x="${Math.min(last[0] + 8, W - 70)}" y="${last[1] - 10}" style="font-weight:700;fill:var(--ink)">${fmt(last[2])}</text>` : '';
  el.innerHTML = `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Profit each month and running profit for the year">${g}${bars}<path d="${path}" fill="none" stroke="var(--s1)" stroke-width="2.5" stroke-linejoin="round"/>${dots}${lab}</svg>`;
}

/* ---------- daily entries ---------- */
function vEntries() {
  const ym = UI.month, [y, m] = ym.split('-').map(Number), n = daysIn(y, m), rows = []; let cA = 0, cW = 0, cM = 0;
  for (let i = n; i >= 1; i--) {
    const ds = `${ym}-${String(i).padStart(2, '0')}`; if (ds > TODAY) continue; const d = NIGHTS[ds], st = statusOf(ds);
    if (st === 'approved') cA++; if (st === 'submitted') cW++; if (st === 'missing') cM++;
    if (!d) { if (ds < FIRST && ds !== TODAY) continue;
      rows.push(`<tr><td><b>${shortD(ds)}</b><span class="s2">${DOW[dO(ds).getUTCDay()]}</span></td><td class="muted">—</td><td class="n">—</td><td class="n">—</td><td class="n">—</td><td>${pill(ds === TODAY ? 'draft' : 'missing')}</td><td class="n"><button class="btn sm" data-act="startday" data-v="${ds}">Add entry</button> <button class="btn sm ghost" data-act="closeday" data-v="${ds}">Mark closed</button></td></tr>`); continue; }
    const c = dayCalc(d);
    rows.push(`<tr class="click" data-act="open" data-v="${ds}"><td><b>${shortD(ds)}</b><span class="s2">${DOW[dO(ds).getUTCDay()]}</span></td><td>${esc(d.by || '')}</td><td class="n">${d.status === 'closed' ? '—' : fmtN(c.sales)}</td><td class="n">${d.status === 'closed' ? '—' : fmtN(c.pl)}</td><td class="n">${c.variance == null ? '<span class="muted">—</span>' : Math.abs(c.variance) <= 20 ? '<span style="color:var(--good)">OK</span>' : `<span class="neg">${fmt(c.variance)}</span>`}</td><td>${pill(d.status)}</td><td class="n"><button class="btn sm ${d.status === 'submitted' && isOwner() ? 'pri' : ''}">${d.status === 'submitted' && isOwner() ? 'Review' : 'Open'}</button></td></tr>`);
  }
  const cal = UI.entView === 'cal';
  const body = `<div class="ent-top">${monthPick(ym)}<div class="seg" role="group" aria-label="View"><button data-act="entview" data-v="list" aria-pressed="${!cal}">${ic('list', 15)} List</button><button data-act="entview" data-v="cal" aria-pressed="${cal}">${ic('cal', 15)} Calendar</button></div></div>
    <div class="row"><span class="pill p-approved">${cA} approved</span><span class="pill p-submitted">${cW} waiting</span><span class="pill p-missing">${cM} nothing entered</span>${cal ? `<span class="seg sm" style="margin-left:auto"><button data-act="calmode" data-v="status" aria-pressed="${UI.calMode !== 'heat'}">Status</button><button data-act="calmode" data-v="heat" aria-pressed="${UI.calMode === 'heat'}">Busy nights</button></span>` : ''}</div>
    ${cal ? calView(ym) : `<section class="card">${rows.length ? `<div class="tbl"><table><thead><tr><th>Night</th><th>Entered by</th><th class="n">Sales</th><th class="n">Costs</th><th class="n">Till</th><th>Status</th><th></th></tr></thead><tbody>${rows.join('')}</tbody></table></div>` : '<p class="muted">No nights in this month yet.</p>'}</section>`}`;
  return ['Daily entries', 'Every night of the month. Open one to check and approve it.', body];
}


const kfmt = v => Math.abs(v) >= 1000 ? (v / 1000).toFixed(v >= 10000 ? 0 : 1).replace(/\.0$/, '') + 'k' : String(Math.round(v));
function calView(ym) {
  const [y, m] = ym.split('-').map(Number), n = daysIn(y, m), first = (dO(`${ym}-01`).getUTCDay() + 6) % 7, heat = UI.calMode === 'heat';
  const info = {}; let max = 0;
  for (let i = 1; i <= n; i++) { const ds = `${ym}-${String(i).padStart(2, '0')}`, d = NIGHTS[ds]; let st = ds > TODAY ? 'future' : statusOf(ds); if (!d && ds < FIRST) st = 'none';
    const c = d && d.status !== 'closed' ? dayCalc(d) : null; info[ds] = { st, d, c }; if (c && c.sales > max) max = c.sales; }
  const cells = []; for (let i = 0; i < first; i++) cells.push(null); for (let i = 1; i <= n; i++) cells.push(`${ym}-${String(i).padStart(2, '0')}`); while (cells.length % 7) cells.push(null);
  const lab = { approved: 'Approved', submitted: 'Waiting', missing: 'Nothing entered', closed: 'Closed', draft: 'Being entered', empty: 'Tonight', future: '', none: '' };
  let html = ''; const sel = UI.calSel && UI.calSel.startsWith(ym) ? UI.calSel : null;
  for (let w = 0; w < cells.length / 7; w++) {
    let ws = 0, wp = 0;
    for (let j = 0; j < 7; j++) { const ds = cells[w * 7 + j]; if (!ds) { html += '<div class="cd out"></div>'; continue; }
      const { st, c } = info[ds], warn = c && c.variance != null && Math.abs(c.variance) > 20; if (c) { ws += c.sales; wp += c.sales - c.pl; }
      const lvl = heat && c && max ? Math.ceil(c.sales / max * 5) : 0;
      html += `<button class="cd s-${st}${heat ? ' heat h' + lvl : ''}${ds === TODAY ? ' today' : ''}${ds === sel ? ' sel' : ''}" data-act="calday" data-v="${ds}"${st === 'future' || st === 'none' ? ' disabled' : ''} title="${shortD(ds)} · ${lab[st]}">
        <span class="cd-h"><b>${+ds.slice(8)}</b>${warn ? '<span class="cd-w" title="Till short or over">!</span>' : ''}<i class="cd-dot"></i></span>
        ${c ? `<span class="cd-s tn">${fmt(c.sales)}</span>${isOwner() ? `<span class="cd-p tn ${c.sales - c.pl < 0 ? 'neg' : ''}">${fmtN(c.sales - c.pl)} profit</span>` : `<span class="cd-p tn">${fmtN(c.pl)} paid out</span>`}<span class="cd-k tn">${kfmt(c.sales)}</span>` : `<span class="cd-l">${lab[st]}</span>`}</button>`; }
    html += `<div class="cd wk"><small>Week</small><span class="tn">${ws ? fmt(ws) : '—'}</span><span class="tn cd-p">${ws && isOwner() ? fmtN(wp) + ' profit' : ''}</span></div>`;
  }
  let panel = '';
  if (sel) { const { st, d, c } = info[sel];
    panel = `<div class="cal-sel"><div><b>${DOW[dO(sel).getUTCDay()]} ${shortD(sel)}</b> ${pill(st === 'missing' ? 'missing' : d ? d.status : 'draft')}${c ? `<div class="muted small">Sales ${fmt(c.sales)} · Paid out ${fmt(c.pl)}${isOwner() ? ` · Profit ${fmt(c.sales - c.pl)}` : ''}${c.variance != null && Math.abs(c.variance) > 20 ? ` · <span class="neg">Till ${fmt(c.variance)}</span>` : ''}</div>` : ''}</div>
      <div class="row">${d ? `<button class="btn sm pri" data-act="open" data-v="${sel}">${d.status === 'submitted' ? 'Review' : 'Open'}</button>` : `<button class="btn sm pri" data-act="startday" data-v="${sel}">Add entry</button><button class="btn sm" data-act="closeday" data-v="${sel}">Mark closed</button>`}</div></div>`; }
  const key = heat ? `<span>Quiet</span><i class="cd-dot h1"></i><i class="cd-dot h2"></i><i class="cd-dot h3"></i><i class="cd-dot h4"></i><i class="cd-dot h5"></i><span>Busy</span>` : `<span><i class="cd-dot k-approved"></i>Approved</span><span><i class="cd-dot k-submitted"></i>Waiting</span><span><i class="cd-dot k-missing"></i>Nothing entered</span><span><i class="cd-dot k-closed"></i>Closed</span><span><b class="cd-w">!</b> Till short/over</span>`;
  return `<section class="card cal"><div class="cal-g">${['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map(d => `<div class="cal-dh">${d}</div>`).join('')}<div class="cal-dh wk">Week</div>${html}</div>${panel}<div class="cal-key">${key}</div></section>`;
}
/* ---------- entry form ---------- */
function canEdit(d) { if (!d) return false; if (ME.role === 'staff') return d.status === 'draft' && UI.date === TODAY; return d.status === 'draft' || d.status === 'submitted'; }
// A locked amount is shown as text with thousands separators (a number box can't show commas).
const amtTxt = v => Number(v).toLocaleString('en-US', { maximumFractionDigits: 2 });
const mi = (id, v, dis, attrs = '') => dis ? `<div class="money ro"><span class="ro-amt" id="${id}">${v == null || v === '' ? '0' : amtTxt(v)}</span></div>` : `<div class="money"><input type="number" inputmode="decimal" min="0" step="any" id="${id}" value="${v == null || v === '' ? '' : v}" ${dis ? 'disabled' : ''} ${attrs} placeholder="0"></div>`;
function entryForm(date) {
  const d = NIGHTS[date], ed = canEdit(d), T = th();
  // Opening float = the cash counted on the last night before this one (set automatically, can't be typed over).
  const pc = prevCount(date); if (pc) d.float = pc.amt;
  const c = dayCalc(d);
  const CF = CFG.commFrom || 'staff', drinks = CFG.drinkPrice ? n0(d.inc[CF]) / CFG.drinkPrice : 0;
  const sales = INC.filter(x => !x.legacy || n0(d.inc[x.k])).map(x => `<div class="fl"><label for="inc-${x.k}">${cn(x)}${!T ? `<small>${x.th}</small>` : ''}${x.k === 'bar' && CF === 'staffcomm' ? `<small>${T ? 'รวมเครื่องดื่มพนักงานตามราคาจริง' : 'Include staff drinks at their price'}</small>` : ''}${x.k === CF ? `<span class="hint" id="drinks">${Number.isInteger(drinks) && drinks > 0 ? `${drinks} ${T ? 'แก้ว' : 'drinks'} × ฿${CFG.drinkPrice}` : ''}</span>` : ''}</label>${mi('inc-' + x.k, d.inc[x.k], !ed, `data-f="inc" data-k="${x.k}"`)}</div>`).join('');
  // A to Z so lines are easy to find; "Other costs" stays last.
  const cats = EXP.filter(x => !x.legacy || d.exp.some(l => l.cat === x.k))
    .sort((a, b) => (a.k === 'othercost') - (b.k === 'othercost') || cn(a).localeCompare(cn(b)));
  const lines = d.exp.map(l => {
    const fl = [];
    if (l.auto) fl.push(`<span class="pill p-lime">${T ? 'คำนวณอัตโนมัติ' : 'Automatic'}${CF === 'staffcomm' && n0(d.inc.staff) ? '' : ': '}${CF === 'staffcomm' && n0(d.inc.staff) ? '' : CF === 'staffcomm' ? (T ? 'เท่ากับค่าคอมมิชชั่นพนักงาน' : 'same as Staff commissions') : `${(CFG.commRate * 100).toFixed(1)}% ${T ? 'ของยอดเครื่องดื่มพนักงาน' : 'of staff drinks'}`}</span>`);
    if (isOwnerPaid(l.paid)) fl.push(`<span class="pill p-info">${T ? `เพิ่มในยอดที่ค้าง${esc(paidWho(l.paid))}` : `Added to what’s owed to ${esc(l.paid === 'owner' && PAYERS().length ? 'the owner' : paidWho(l.paid))}`}</span>`);
    if (l.receipt === false && n0(l.amt) >= CFG.receiptFlag) fl.push(`<span class="pill p-submitted">${T ? 'ไม่มีใบเสร็จ' : `No receipt for ฿${CFG.receiptFlag}+`}</span>`);
    let rc = '';
    if (typeof l.receipt === 'string') rc = `<a class="rc has" href="${esc(l.receipt)}" target="_blank" rel="noopener">${T ? 'ใบเสร็จ ✓' : 'Receipt ✓'}</a>${ed ? `<label class="rc" title="Replace photo">${T ? 'เปลี่ยน' : 'Replace'}<input type="file" accept="image/*" capture="environment" data-rcpt="${l.id}"></label>` : ''}`;
    else if (l.receipt === false && ed) rc = `<label class="rc">${T ? 'ถ่ายรูปใบเสร็จ' : 'Add receipt photo'}<input type="file" accept="image/*" capture="environment" data-rcpt="${l.id}"></label>`;
    else if (l.receipt === false) rc = `<span class="rc">${T ? 'ไม่มีใบเสร็จ' : 'No receipt'}</span>`;
    return `<div class="xl"><div class="cat"><select aria-label="Category" data-lf="cat" data-id="${l.id}" ${!ed || l.auto ? 'disabled' : ''}>${cats.map(x => `<option value="${x.k}" ${x.k === l.cat ? 'selected' : ''}>${esc(cn(x))}</option>`).join('')}</select></div>
      <div>${mi('amt-' + l.id, l.amt, !ed, `data-lf="amt" data-id="${l.id}" aria-label="Amount"`)}</div>
      <div><select aria-label="Paid from" data-lf="paid" data-id="${l.id}" ${!ed ? 'disabled' : ''}>${Object.keys(CFG.paid).filter(k => !CFG.paid[k].legacy || l.paid === k).map(k => `<option value="${k}" ${l.paid === k ? 'selected' : ''}>${esc(paidLabel(k))}</option>`).join('')}</select></div>
      <div class="acts">${rc}${ed ? `<button class="del" data-act="delline" data-id="${l.id}" aria-label="Remove">✕</button>` : ''}</div>
      <div class="note"><input type="text" maxlength="500" data-lf="note" data-id="${l.id}" value="${esc(l.note)}" placeholder="${T ? 'ซื้ออะไร (ร้าน / รายการ)' : 'What was it for? (shop, item)'}" ${!ed ? 'disabled' : ''} aria-label="Note"></div>
      <div class="flags">${fl.join('')}</div></div>`;
  }).join('');
  const H = (n, t, h, r = '') => `<div class="card-h"><h2><span class="step">${n}</span>${t}</h2>${r}</div><p class="help">${h}</p>`;
  return `<div class="formgrid">
      <section class="card">${H(1, T ? 'ยอดขาย' : 'Sales', T ? 'ใส่ยอดรวมคืนนี้ของแต่ละประเภท' : 'Tonight’s total for each kind of sale.', `<b class="tn" id="o-sales">${fmt(c.sales)}</b>`)}${sales}</section>
      <div style="display:flex;flex-direction:column;gap:18px">
      <section class="card">${H(2, T ? 'ลูกค้าจ่ายด้วย' : 'How customers paid', T ? 'ใส่เฉพาะ QR บัตร และ Grab ระบบคิดเงินสดให้' : 'Only QR, card and Grab. Cash is worked out for you.')}
        ${CFG.cashWorking ? `<div class="calc sub"><span>${T ? 'ยอดขายรวม' : 'Total sales'}</span><b class="v" id="o-ts">${fmt(c.sales)}</b></div>` : ''}
        <div class="fl"><label for="f-qr">QR / PromptPay</label>${mi('f-qr', d.qr, !ed, 'data-f="qr"')}</div>
        <div class="fl"><label for="f-card">${T ? 'บัตรเครดิต' : 'Card'}</label>${mi('f-card', d.card, !ed, 'data-f="card"')}</div>
        <div class="fl"><label for="f-grab">Grab<small>${T ? 'ยอดที่ Grab จ่ายให้ร้าน' : 'Orders paid through the Grab app'}</small></label>${mi('f-grab', d.grab, !ed, 'data-f="grab"')}</div>
        ${CFG.cashWorking ? `<div class="calc sub"><span>${T ? 'รวมที่ไม่ใช่เงินสด' : 'Total non-cash (QR + card + Grab)'}</span><b class="v" id="o-nc">− ${fmt(c.sales - c.cashSales)}</b></div>` : ''}
        <div class="calc"><span>${T ? 'ขายเงินสด' : 'Cash sales'}${CFG.cashWorking ? `<small class="muted xs" style="display:block;font-weight:400">${T ? 'ยอดขายรวม ลบ ที่ไม่ใช่เงินสด' : 'Total sales minus non-cash'}</small>` : ''}</span><b class="v" id="o-cs">${fmt(c.cashSales)}</b></div></section>
      <section class="card">${H(4, T ? 'นับเงินสด' : 'Count the cash', T ? 'นับเงินในลิ้นชักตอนปิดร้าน' : 'Count the drawer at closing. The app tells you if it’s short or over.')}
        <div class="fl"><label for="f-float">${T ? 'เงินทอนตั้งต้น' : 'Opening float'}<small>${pc ? (T ? `${pc.counted ? 'ยอดเงินที่นับได้' : 'ยอดเงินคงเหลือ'}เมื่อ ${longD(pc.date)} (อัตโนมัติ)` : `${pc.counted ? 'Cash counted' : 'Closing balance (should be in the till)'} on ${longD(pc.date)}, carried over automatically.`) : CFG.cashWorking ? (T ? 'เงินในลิ้นชักตอนเปิดร้าน ยกมาจากคืนก่อนอัตโนมัติ' : 'Cash in the till when you opened. Carried over from the last night automatically.') : (T ? 'เงินทอนตอนเปิดร้าน' : 'Change in the till when you opened')}</small></label>${mi('f-float', d.float, !ed || !!pc, 'data-f="float"')}</div>
        ${CFG.cashWorking ? `<div class="calc sub"><span>${T ? 'บวก ขายเงินสด (ขั้น 2)' : 'Plus cash sales (step 2)'}</span><b class="v" id="o-cs4">+ ${fmt(c.cashSales)}</b></div>
        <div class="calc sub"><span>${T ? 'ลบ เงินที่จ่ายออกจากลิ้นชัก (ขั้น 3)' : 'Minus cash paid out from the till (step 3)'}</span><b class="v" id="o-till">− ${fmt(c.till)}</b></div>` : ''}
        <div class="fl"><label for="f-banked">${CFG.cashWorking ? (T ? 'ลบ นำฝากธนาคาร' : 'Minus taken to the bank') : (T ? 'นำฝากธนาคาร' : 'Taken to the bank')}</label>${mi('f-banked', d.banked, !ed, 'data-f="banked"')}</div>
        ${CFG.topup ? `<div class="fl"><label for="f-topup">${CFG.cashWorking ? (T ? 'บวก เงินที่เติมเข้าลิ้นชัก' : 'Plus cash added to the till') : (T ? 'เงินที่เติมเข้าลิ้นชัก' : 'Cash added to the till')}<small>${T ? 'เช่น เจ้าของเติมเงินเพราะเงินขาด ไม่นับเป็นยอดขาย' : 'e.g. the owner topping up a shortage. Not counted as sales.'}</small></label>${mi('f-topup', d.topup, !ed, 'data-f="topup"')}</div>
        <div class="fl fl-note" id="topupnote-row" ${n0(d.topup) || d.topupNote ? '' : 'hidden'}><input type="text" id="f-topupnote" maxlength="500" data-f="topupNote" value="${esc(d.topupNote)}" placeholder="${T ? 'ใครเติม และทำไม' : 'Who added it and why? (e.g. Ron, short on 3 Dec)'}" ${!ed ? 'disabled' : ''} aria-label="Reason for adding cash"></div>` : ''}
        <div class="calc tot"><span>${T ? 'เงินสดที่ควรมี' : 'Should be in the till'}</span><b class="v" id="o-exp">${c.expected == null ? '—' : fmt(c.expected)}</b></div>
        <div class="fl"><label for="f-counted">${T ? 'เงินสดที่นับได้' : 'Cash counted'}</label>${mi('f-counted', d.counted, !ed, 'data-f="counted"')}</div>
        <div class="calc"><span>${T ? 'ส่วนต่าง' : 'Difference'}</span><span id="o-var">${varPill(c)}</span></div></section>
      </div></div>
    <section class="card">${H(3, T ? 'จ่ายออกวันนี้' : 'Paid out today', T ? 'ทุกอย่างที่จ่ายจากลิ้นชัก พร้อมรูปใบเสร็จ' : 'Everything bought today. Pick what it was, the amount, and add a photo of the receipt.')}
      <div>${lines || `<p class="muted">${T ? 'ยังไม่มีรายการ' : 'Nothing paid out yet.'}</p>`}</div>${ed ? `<button class="btn sm" data-act="addline" style="margin-top:12px">${ic('plus', 16)} ${T ? 'เพิ่มค่าใช้จ่าย' : 'Add expense'}</button>` : ''}</section>
    <section class="card">${H(5, T ? 'หมายเหตุ' : 'Notes', T ? 'มีอะไรผิดปกติไหม' : 'Anything unusual tonight?')}<textarea id="f-note" rows="3" maxlength="2000" data-f="note" ${!ed ? 'disabled' : ''} placeholder="${T ? 'เช่น ของแตก ไฟดับ' : 'Breakages, free drinks, a power cut…'}">${esc(d.note)}</textarea></section>`;
}
function varPill(c) {
  if (c.variance == null) return `<span class="muted small">${th() ? 'ใส่เงินทอนและยอดที่นับ' : 'Enter float and count'}</span>`;
  const v = c.variance, a = Math.abs(v);
  return a <= 20 ? `<span class="pill p-approved">${th() ? 'ตรง' : 'Balanced'}</span>` : `<span class="pill ${a <= 200 ? 'p-submitted' : 'p-missing'}">${v < 0 ? (th() ? 'ขาด' : 'Short') : (th() ? 'เกิน' : 'Over')} ${fmt(a)}</span>`;
}
function sumBar(date, actions, showSave) {
  const c = dayCalc(NIGHTS[date]);
  return `<div class="sumbar"><div class="figs"><div><small>${th() ? 'ยอดขาย' : 'Sales'}</small><b id="b-s">${fmt(c.sales)}</b></div><div><small>${th() ? 'จ่ายออก' : 'Paid out'}</small><b id="b-e">${fmt(c.pl)}</b></div>${isOwner() ? `<div><small>${th() ? 'กำไรคืนนี้' : 'Tonight’s profit'}</small><b id="b-n">${fmt(c.net)}</b></div>` : ''}</div>
    <div class="row">${showSave ? `<span class="small" id="savestate" style="opacity:.8"></span>` : ''}${actions}</div></div>`;
}
function upd() {
  const d = NIGHTS[UI.date]; if (!d) return; const c = dayCalc(d); const s = (i, v) => { const e = document.getElementById(i); if (e) e.innerHTML = v; };
  s('o-sales', fmt(c.sales)); s('o-cs', fmt(c.cashSales)); s('o-ts', fmt(c.sales)); s('o-nc', '− ' + fmt(c.sales - c.cashSales)); s('o-cs4', '+ ' + fmt(c.cashSales)); s('o-till', '− ' + fmt(c.till)); s('o-exp', c.expected == null ? '—' : fmt(c.expected)); s('o-var', varPill(c)); const tn = document.getElementById('topupnote-row'); if (tn && n0(d.topup)) tn.hidden = false; s('b-s', fmt(c.sales)); s('b-e', fmt(c.pl)); s('b-n', fmt(c.net));
  const dr = CFG.drinkPrice ? n0(d.inc[CFG.commFrom || 'staff']) / CFG.drinkPrice : 0; s('drinks', Number.isInteger(dr) && dr > 0 ? `${dr} ${th() ? 'แก้ว' : 'drinks'} × ฿${CFG.drinkPrice}` : '');
}

function vNight() {
  UI.date = TODAY; const T = th();
  if (!NIGHTS[TODAY]) NIGHTS[TODAY] = newDay(TODAY);
  const d = NIGHTS[TODAY];
  if (d.status !== 'draft') {
    const c = dayCalc(d), done = d.status === 'closed';
    return [T ? 'คืนนี้' : 'Tonight', longD(TODAY), `<section class="card"><div class="done"><span class="ok">${ic('check', 26)}</span><div><h2 style="font-size:20px">${done ? (T ? 'คืนนี้ร้านปิด' : 'Marked as closed tonight') : (T ? `ส่งให้ ${esc(MGR())} แล้ว` : `Sent to ${esc(MGR())}`)}</h2><p class="muted" style="margin:4px 0 0">${T ? 'ตอนนี้แก้ไขไม่ได้แล้ว' : `It’s locked now. If something is wrong, tell ${esc(MGR())}.`}</p></div></div></section>
      ${done ? '' : `<div class="kpis"><div class="card kpi"><div class="v tn">${fmt(c.sales)}</div><div class="l">${T ? 'ยอดขาย' : 'Sales'}</div></div><div class="card kpi"><div class="v tn">${fmt(c.pl)}</div><div class="l">${T ? 'จ่ายออก' : 'Paid out'}</div></div><div class="card kpi"><div class="v">${varPill(c)}</div><div class="l">${T ? 'นับเงินสด' : 'Cash count'}</div></div></div>`}`];
  }
  const started = d.by && d.by !== ME.name ? `<div class="banner b-warn">${T ? `${esc(d.by)} เริ่มกรอกไว้แล้ว คุณกรอกต่อได้` : `${esc(d.by)} started tonight’s form. You can carry on with it.`}</div>` : '';
  return [T ? 'ปิดยอดคืนนี้' : 'Close the night', `${longD(TODAY)} · ${T ? 'บันทึกอัตโนมัติขณะพิมพ์' : 'saves as you type'}`,
    `<div class="banner b-info">${T ? `สวัสดี ${esc(ME.name)} กรอกขั้นตอน 1 ถึง 5 แล้วกดส่ง` : `Hi ${esc(ME.name)}. Fill in steps 1 to 5, then press <b>Send to ${esc(MGR())}</b>.`}</div>${started}${entryForm(TODAY)}${sumBar(TODAY, `<button class="btn" data-act="submit">${T ? `ส่งให้ ${esc(MGR())}` : `Send to ${esc(MGR())}`}</button>`, true)}`];
}
function vMine() {
  const mine = Object.keys(NIGHTS).filter(k => NIGHTS[k].byId === ME.id && !NIGHTS[k]._new).sort().reverse();
  const body = mine.length ? `<section class="card"><div class="tbl"><table><thead><tr><th>${th() ? 'วันที่' : 'Night'}</th><th class="n">${th() ? 'ยอดขาย' : 'Sales'}</th><th class="n">${th() ? 'จ่ายออก' : 'Paid out'}</th><th class="n">${th() ? 'นับเงิน' : 'Till'}</th><th>${th() ? 'สถานะ' : 'Status'}</th></tr></thead><tbody>
    ${mine.map(k => { const d = NIGHTS[k], c = dayCalc(d); return `<tr class="click" data-act="open" data-v="${k}"><td><b>${shortD(k)}</b><span class="s2">${DOW[dO(k).getUTCDay()]}</span></td><td class="n">${fmtN(c.sales)}</td><td class="n">${fmtN(c.pl)}</td><td class="n">${c.variance == null ? '—' : Math.abs(c.variance) <= 20 ? 'OK' : fmt(c.variance)}</td><td>${pill(d.status)}</td></tr>`; }).join('')}</tbody></table></div></section>`
    : `<section class="card empty"><p class="muted">${th() ? 'ยังไม่มีรายการ' : 'Nothing yet. Your nights show here after you send them.'}</p></section>`;
  return [th() ? 'รายการของฉัน' : 'My entries', th() ? 'คืนที่คุณกรอก' : 'Nights you closed', body];
}
function vEntry() {
  const date = UI.date, d = NIGHTS[date];
  const back = `<button class="btn sm" data-act="go" data-v="${ME.role === 'staff' ? 'mine' : 'entries'}">← ${ME.role === 'staff' ? 'My entries' : 'Daily entries'}</button>`;
  if (!d) return [longD(date), '', `${back}<section class="card empty"><p>Nothing entered for this night.</p></section>`];
  if (d.status === 'closed') return [longD(date), '', `${back}<section class="card empty"><h3>Bar closed</h3><p class="muted">No trading this night.</p>${ME.role !== 'staff' ? `<button class="btn" data-act="unclose">Undo</button>` : ''}</section>`];
  let banner = '', acts = '';
  if (ME.role === 'owner') {
    if (d.status === 'submitted') { banner = `<div class="banner b-warn"><b>Check and approve.</b> ${esc(d.by)} sent this${d.submittedAt ? ` at ${d.submittedAt.slice(11)}` : ''}. Check the till and the receipts, fix anything, then approve. It counts in the I&amp;E once approved.</div>`; acts = `<button class="btn ghost" data-act="sendback">Send back</button><button class="btn" data-act="approve">Approve</button>`; }
    if (d.status === 'approved') { banner = `<div class="banner b-good"><b>Approved${d.approvedBy ? ` by ${esc(d.approvedBy)}` : ''}.</b> This night is locked. Only an owner can reopen it.</div>`; acts = `<button class="btn ghost" data-act="reopen">Reopen</button>`; }
    if (d.status === 'draft') { banner = `<div class="banner b-info">Being filled in by ${esc(d.by || '')}.</div>`; acts = `<button class="btn" data-act="approve">Approve</button>`; }
  } else if (ME.role === 'manager') {
    // Managers fill in and submit; an owner approves.
    if (d.status === 'submitted') { banner = `<div class="banner b-warn"><b>Waiting for ${esc(MGR())} to approve.</b> ${esc(d.by)} sent this${d.submittedAt ? ` at ${d.submittedAt.slice(11)}` : ''}. You can still fix it until it is approved.</div>`; acts = `<button class="btn ghost" data-act="sendback">Send back</button>`; }
    if (d.status === 'approved') banner = `<div class="banner b-good"><b>Approved${d.approvedBy ? ` by ${esc(d.approvedBy)}` : ''}.</b> This night is locked.</div>`;
    if (d.status === 'draft') { banner = `<div class="banner b-info">${d.by ? `Being filled in by ${esc(d.by)}. ` : ''}Fill in steps 1 to 5, then send it to ${esc(MGR())} to approve.</div>`; acts = `<button class="btn pri" data-act="submit">Send for approval</button>`; }
  } else banner = d.status === 'approved' ? `<div class="banner b-good">Approved. Thanks!</div>` : `<div class="banner b-warn">Sent to ${esc(MGR())}. You can’t change it now.</div>`;
  return [longD(date), d.by ? `Entered by ${esc(d.by)}${d.by === 'Excel import' ? ' · from the old spreadsheet' : ''}` : '', `<div class="row between">${back}${pill(d.status)}</div>${banner}${entryForm(date)}${sumBar(date, acts, canEdit(d))}`];
}

/* ---------- payroll ---------- */
const PV = () => UI.payView || PAY;
function payList() {
  if (UI.payList !== undefined || !PAY) return;
  UI.payList = null;
  api('GET', '/api/payroll/periods').then(r => { UI.payList = r.periods; if (UI.view === 'payroll') render(); }).catch(() => { UI.payList = []; });
}
function vPayroll() {
  if (!PAY) return ['Payroll', '', `<section class="card empty"><p class="muted">No pay period yet.</p>${ME.role === 'owner' ? '<button class="btn pri" data-act="paystart">Start a pay period</button>' : ''}</section>`];
  payList();
  const P = PV(), past = P.id !== PAY.id, lock = P.status !== 'draft'; let tg = 0, tp = 0; /* a reopened past period can be changed too */
  const rows = P.rows.map(r => {
    const p = payCalc(r); tg += p.gross; tp += p.pay;
    const inp = f => `<input type="number" min="0" step="any" value="${r[f] || ''}" placeholder="0" data-pf="${f}" data-id="${r.id}" ${lock ? 'disabled' : ''} aria-label="${f} ${esc(r.n)}">`;
    return `<tr><td><button class="btn ghost sm slipname" style="padding:0" data-act="slip" data-id="${r.id}" title="View payslip"><b>${esc(r.n)}</b></button><span class="s2">${esc(r.p || '')}</span><button class="btn sm slipm" data-act="slip" data-id="${r.id}" aria-label="View ${esc(r.n)}’s payslip">${ic('print', 14)} Payslip</button></td><td>${inp('m')}</td><td>${inp('abs')}</td><td>${inp('fine')}</td><td>${inp('bonus')}</td><td>${inp('adv')}</td><td>${inp('rent')}</td><td>${inp('elec')}</td><td><input type="text" class="pnote" maxlength="500" value="${esc(r.note || '')}" placeholder="Comment on payslip" data-pn data-id="${r.id}" ${(past && lock) || ME.role !== 'owner' ? 'disabled' : ''} aria-label="Payslip comment for ${esc(r.n)}"></td><td class="n" id="pg-${r.id}">${fmtN(p.gross)}</td><td class="n" id="pp-${r.id}"><b>${fmtN(p.pay)}</b></td><td id="pf-${r.id}">${p.carry > 0 ? `<span class="pill p-missing">${fmt(p.carry)} to next pay</span>` : ''}</td><td class="pact"><button class="btn sm" data-act="slip" data-id="${r.id}" title="View and print ${esc(r.n)}’s payslip" aria-label="View ${esc(r.n)}’s payslip">${ic('print', 15)} Payslip</button>${lock ? '' : `<button class="del" data-act="payrm" data-id="${r.id}" aria-label="Remove ${esc(r.n)}">✕</button>`}</td></tr>`;
  }).join('');
  let act = '';
  const owner = ME.role === 'owner';
  if (P.status === 'draft') act = owner ? `${past ? '<span class="pill p-submitted">Reopened</span> ' : ''}<button class="btn pri" data-act="payapprove">Approve payroll</button>` : `<span class="pill p-submitted">${esc(OWN())} approves when ready</span>`;
  else act = `<span class="pill p-approved">Approved${P.approvedBy ? ` by ${esc(P.approvedBy)}` : ''}</span>${owner ? ` <button class="btn" data-act="payreopen">Reopen payroll</button>` : ''}${owner && !past ? ' <button class="btn pri" data-act="paystart">Start next pay period</button>' : ''}`;
  const print = P.rows.length ? `<button class="btn" data-act="payprint">${ic('print', 17)} Print all payslips</button>` : '';
  const L = UI.payList;
  const pick = L && L.length > 1 ? `<label class="row small" style="gap:8px">Pay period <select data-paypick aria-label="Pay period">${L.map(x => `<option value="${x.id}" ${x.id === P.id ? 'selected' : ''}>${esc(x.period)}${x.id === PAY.id ? ' (current)' : x.status === 'draft' ? ' (not approved)' : ''}</option>`).join('')}</select></label>` : '';
  const add = lock ? '' : `<form id="payadd" class="row" style="margin-top:14px"><input type="text" id="pa-n" placeholder="Name" required maxlength="80" style="width:160px"><input type="text" id="pa-p" placeholder="Position" maxlength="60" style="width:140px"><input type="number" id="pa-m" placeholder="Monthly salary" min="0" required style="width:150px"><button class="btn sm" type="submit">${ic('plus', 16)} Add person</button></form>`;
  const banner = past ? `<div class="banner b-info">${lock ? 'You’re looking at a past pay period. To correct it, tap <b>Reopen payroll</b>. You can open and print its payslips.' : 'This past pay period is reopened. Make your corrections, then tap <b>Approve payroll</b>. Its pay is not counted in the books until it is approved again.'} <button class="btn sm" data-act="paycur">Back to current pay period</button></div>` : '';
  return ['Payroll', `${P.period} · half-month pay`, `${banner}<div class="row between"><p class="muted small" style="margin:0;max-width:70ch">Half the monthly salary, minus days off (monthly × 12 ÷ 365 per day) and late fines, plus any bonus or other payment, gives gross. Rent, electricity and advances come off to give net pay. Anything owed beyond that carries to the next pay. Tap <b>Payslip</b> (or a name) to see one person’s payslip and print it.</p><div class="row">${pick}${print}${act}</div></div>
    <section class="card"><label for="paymsg" style="display:block;font-weight:700;margin-bottom:4px">Message to all staff</label><p class="muted small" style="margin:0 0 8px">Printed on every payslip for ${esc(P.period)}. Leave empty for none.</p>
      <textarea id="paymsg" data-pmsg rows="2" maxlength="2000" placeholder="e.g. Merry Christmas! Thank you all for a great month." ${(past && lock) || ME.role !== 'owner' ? 'disabled' : ''} style="width:100%">${esc(P.message || '')}</textarea></section>
    <section class="card"><div class="tbl"><table class="pay"><thead><tr><th>Staff</th><th>Monthly</th><th>Days off</th><th>Late fine</th><th>Bonus / other</th><th>Advance</th><th>Rent</th><th>Electric</th><th>Comment</th><th class="n">Gross</th><th class="n">Net pay</th><th></th><th></th></tr></thead>
    <tbody>${rows}<tr class="tot"><td>${P.rows.length} staff</td><td colspan="8"></td><td class="n" id="pg-t">${fmtN(tg)}</td><td class="n" id="pp-t">${fmtN(tp)}</td><td></td><td></td></tr></tbody></table></div>${add}</section>`];
}
/** The comments on a payslip: this person's comment, then the message to all staff. */
const slipNotes = (r, P) => [r.note ? ['Note for you', r.note] : null, P.message ? ['Message to all staff', P.message] : null].filter(Boolean);
/** Payslip lines, shared by the on-screen slip and the printed one. */
function slipLines(r) {
  const p = payCalc(r), out = [['Half-month salary', 'เงินเดือนครึ่งเดือน', p.half, '']];
  if (p.absDed) out.push([`Days off (${r.abs})`, 'หักขาดงาน', -p.absDed, '']);
  if (n0(r.fine)) out.push(['Late fine', 'ปรับมาสาย', -n0(r.fine), '']);
  if (n0(r.bonus)) out.push(['Bonus / other payment', 'โบนัส / เงินพิเศษ', n0(r.bonus), '']);
  out.push(['Gross pay', 'รวมก่อนหัก', p.gross, 't']);
  if (p.rent) out.push(['Room rent', 'ค่าห้อง', -p.rent, '']);
  if (p.elec) out.push(['Electricity', 'ค่าไฟ', -p.elec, '']);
  if (p.adv) out.push(['Advance repaid', 'หักเงินเบิก', -p.adv, '']);
  out.push(['Net pay', 'รับสุทธิ', p.pay, 'net']);
  return { p, lines: out };
}
function slip(id) {
  const P = PV(), r = P.rows.find(x => String(x.id) === String(id)), { p, lines } = slipLines(r);
  const L = ([en, th, v, c]) => `<div class="r ${c === 'net' ? 't' : c}"><span>${en}</span><span>${c === 'net' ? fmt(v) : (v < 0 ? '−' : '') + fmtN(Math.abs(v))}</span></div>`;
  modal(`<div class="row between"><div><span class="xs muted" style="font-weight:700;letter-spacing:.06em">PAYSLIP</span><h3>${esc(r.n)}${r.p ? ' · ' + esc(r.p) : ''}</h3><span class="small muted">${esc(CFG.business)} · ${P.period}</span></div><button class="x" data-act="mclose">✕</button></div>
  <div class="slip">${lines.map(L).join('')}${p.carry ? `<div class="r"><span>Carried to next pay</span><span>${fmt(p.carry)}</span></div>` : ''}</div>
  ${slipNotes(r, P).map(([h, t]) => `<div class="slipnote"><b>${h}</b><p>${esc(t)}</p></div>`).join('')}
  <div class="row" style="justify-content:flex-end;flex-wrap:wrap;gap:8px">
    <button class="btn" data-act="slipshare" data-id="${r.id}">${ic('share', 17)} Share</button>
    <button class="btn" data-act="slipimg" data-id="${r.id}">${ic('dl', 17)} Download</button>
    <button class="btn" data-act="slipprint" data-id="${r.id}">${ic('print', 17)} Print / PDF</button></div>`);
}

/** Draws one payslip as a PNG image (for sharing on LINE, WhatsApp, Messenger, email…). */
function slipImage(r, P) {
  const { p, lines } = slipLines(r), approved = P.status !== 'draft';
  const W = 760, pad = 40, rowH = 38, S = 2;
  const extra = (p.carry ? 1 : 0) + (approved ? 0 : 1);
  const F = (w, z) => `${w} ${z}px "Segoe UI", Tahoma, "Noto Sans Thai", "Sarabun", system-ui, sans-serif`;
  // Comments are wrapped to the slip's width; measured first so the image is tall enough.
  const wrap = (g, text, width) => { const out = []; for (const para of String(text).split('\n')) { let cur = ''; for (const w of para.split(' ')) { const t = cur ? cur + ' ' + w : w; if (cur && g.measureText(t).width > width) { out.push(cur); cur = w; } else cur = t; } out.push(cur); } return out; };
  const mg = document.createElement('canvas').getContext('2d'); mg.font = F(400, 15);
  const notes = slipNotes(r, P).map(([h, t]) => [h, wrap(mg, t, W - pad * 2 - 28)]);
  const notesH = notes.reduce((s, [, ls]) => s + 48 + ls.length * 21, 0);
  const H = 300 + lines.length * rowH + extra * rowH + 90 + notesH;
  const c = document.createElement('canvas'); c.width = W * S; c.height = H * S;
  const g = c.getContext('2d'); g.scale(S, S);
  const d = s => { const [y, m, dd] = s.split('-').map(Number); return new Date(y, m - 1, dd).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }); };
  g.fillStyle = '#ffffff'; g.fillRect(0, 0, W, H);
  g.fillStyle = '#1e4d38'; g.fillRect(0, 0, W, 8);
  let y = 56;
  g.fillStyle = '#17201a'; g.font = F(800, 24); g.fillText(CFG.business || '', pad, y);
  g.textAlign = 'right'; g.fillStyle = '#1e4d38'; g.font = F(800, 20); g.fillText('PAYSLIP', W - pad, y);
  g.textAlign = 'left'; g.fillStyle = '#5b675f'; g.font = F(400, 14); g.fillText(CFG.app || '', pad, y + 22);
  y += 44; g.fillStyle = '#1e4d38'; g.fillRect(pad, y, W - pad * 2, 2);
  y += 34;
  const info = [['Employee', r.n], ['Position', r.p || '—'], ['Pay period', `${d(P.start)} – ${d(P.end)}`], ['Monthly salary', fmt(n0(r.m))]];
  info.forEach(([k, v], i) => { const x = i % 2 ? W / 2 + 10 : pad, yy = y + Math.floor(i / 2) * 44;
    g.fillStyle = '#5b675f'; g.font = F(600, 12); g.fillText(k, x, yy); g.fillStyle = '#17201a'; g.font = F(700, 17); g.fillText(v, x, yy + 22); });
  y += 118;
  if (!approved) { g.fillStyle = '#fff4d6'; g.fillRect(pad, y - 24, W - pad * 2, 32); g.fillStyle = '#7a5600'; g.font = F(700, 13); g.textAlign = 'center'; g.fillText('DRAFT · NOT YET APPROVED', W / 2, y - 3); g.textAlign = 'left'; y += rowH; }
  g.fillStyle = '#5b675f'; g.font = F(600, 12); g.fillText('Description', pad, y); g.textAlign = 'right'; g.fillText('Amount (THB)', W - pad, y); g.textAlign = 'left';
  y += 10; g.fillStyle = '#cfd6cf'; g.fillRect(pad, y, W - pad * 2, 1);
  lines.forEach(([en, th, v, cl]) => {
    const strong = cl === 't' || cl === 'net';
    if (strong) { g.fillStyle = '#17201a'; g.fillRect(pad, y, W - pad * 2, cl === 'net' ? 2 : 1); }
    y += rowH - (cl === 'net' ? 4 : 10);
    g.fillStyle = '#17201a'; g.font = F(cl === 'net' ? 800 : strong ? 700 : 500, cl === 'net' ? 19 : 16); g.fillText(en, pad, y);
    
    g.textAlign = 'right'; g.fillStyle = '#17201a'; g.font = F(cl === 'net' ? 800 : strong ? 700 : 500, cl === 'net' ? 19 : 16); g.fillText(fmt(v), W - pad, y); g.textAlign = 'left';
    y += 10;
  });
  if (p.carry) { y += rowH - 10; g.fillStyle = '#9a3b1e'; g.font = F(600, 14); g.fillText('Still owed, carried to next pay', pad, y); g.textAlign = 'right'; g.fillText(fmt(p.carry), W - pad, y); g.textAlign = 'left'; y += 10; }
  for (const [h, ls] of notes) {
    y += 24; const bh = 30 + ls.length * 21; g.fillStyle = '#f1f6ec'; g.fillRect(pad, y, W - pad * 2, bh); g.fillStyle = '#1e4d38'; g.fillRect(pad, y, 4, bh);
    g.fillStyle = '#1e4d38'; g.font = F(700, 13); g.fillText(h.toUpperCase(), pad + 16, y + 22);
    g.fillStyle = '#17201a'; g.font = F(400, 15); ls.forEach((t, i) => g.fillText(t, pad + 16, y + 44 + i * 21)); y += bh;
  }
  y += 40; g.fillStyle = '#5b675f'; g.font = F(400, 13);
  g.fillText(approved ? `Approved by ${P.approvedBy || OWN()}${P.approvedAt ? ' on ' + d(P.approvedAt.slice(0, 10)) : ''}` : 'Not yet approved', pad, y);
  return new Promise(res => c.toBlob(res, 'image/png'));
}
const slipFile = (r, P) => `Payslip ${r.n} ${P.period}.png`.replace(/[\\/:*?"<>|]/g, '-');
async function slipDownload(r, P) {
  const blob = await slipImage(r, P), url = URL.createObjectURL(blob), a = document.createElement('a');
  a.href = url; a.download = slipFile(r, P); document.body.appendChild(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 30000); toast('Payslip saved as an image');
}
async function slipShare(r, P) {
  const { p } = slipLines(r), text = `Payslip · ${CFG.business}\n${r.n}${r.p ? ' (' + r.p + ')' : ''} · ${P.period}\nNet pay: ${fmt(p.pay)}`;
  const blob = await slipImage(r, P), file = new File([blob], slipFile(r, P), { type: 'image/png' });
  if (navigator.canShare && navigator.canShare({ files: [file] })) {
    try { await navigator.share({ files: [file], title: `Payslip ${r.n}`, text }); } catch (e) { if (e.name !== 'AbortError') toast('Sharing didn’t work. Use Download instead.'); }
    return;
  }
  // Computers without a share sheet: save the image and start an email to attach it to.
  await slipDownload(r, P);
  location.href = `mailto:?subject=${encodeURIComponent(`Payslip ${r.n} · ${P.period}`)}&body=${encodeURIComponent(text + '\n\n(Payslip image attached.)')}`;
  toast('Image saved: attach it to the email that just opened');
}

/** Opens a printable page of payslips (one per person) that can be printed or saved as a PDF. */
function printSlips(rows, P) {
  const d = s => { const [y, m, dd] = s.split('-').map(Number); return new Date(y, m - 1, dd).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }); };
  const money = v => fmt(v);  // whole baht, the same figures as the payroll screen
  const approved = P.status !== 'draft';
  const one = r => { const { p, lines } = slipLines(r); return `<article class="ps">
    <header><div><div class="biz">${esc(CFG.business)}</div><div class="sub">${esc(CFG.app || '')}</div></div><div class="ttl">PAYSLIP</div></header>
    ${approved ? '' : '<div class="draft">DRAFT · NOT YET APPROVED</div>'}
    <table class="who"><tr><th>Employee</th><td>${esc(r.n)}</td><th>Pay period</th><td>${d(P.start)} – ${d(P.end)}</td></tr>
    <tr><th>Position</th><td>${esc(r.p || '—')}</td><th>Monthly salary</th><td>${money(n0(r.m))}</td></tr></table>
    <table class="amt"><thead><tr><th>Description</th><th class="n">Amount (THB)</th></tr></thead><tbody>
    ${lines.map(([en, th, v, c]) => `<tr class="${c}"><td>${en}</td><td class="n">${money(v)}</td></tr>`).join('')}
    ${p.carry ? `<tr class="note"><td>Still owed, carried to next pay</td><td class="n">${money(p.carry)}</td></tr>` : ''}
    </tbody></table>
    ${slipNotes(r, P).map(([h, t]) => `<div class="cm"><b>${h}</b><p>${esc(t)}</p></div>`).join('')}
    <footer><div>${approved ? `Approved by ${esc(P.approvedBy || OWN())}${P.approvedAt ? ' on ' + d(P.approvedAt.slice(0, 10)) : ''}` : 'Not yet approved'}</div>
    <div class="sign"><span>Received by</span><span>Date</span></div></footer></article>`; };
  const title = `Payslips ${P.period}`;
  const html = `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>${esc(title)}</title><style>
  .cm{margin:12px 0 0;padding:10px 14px;border-left:4px solid #1e4d38;background:#f1f6ec}.cm b{display:block;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#1e4d38}.cm p{margin:4px 0 0;white-space:pre-wrap}
  *{box-sizing:border-box}body{margin:0;background:#eef0ec;color:#17201a;font:14px/1.45 "Segoe UI",Tahoma,"Noto Sans Thai","Sarabun",system-ui,sans-serif}
  .bar{position:sticky;top:0;display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:12px 16px;background:#1e4d38;color:#fff}
  .bar button{font:inherit;font-weight:700;padding:10px 18px;border:0;border-radius:10px;background:#fff;color:#1e4d38;cursor:pointer}
  .wrap{max-width:760px;margin:0 auto;padding:16px}
  .ps{background:#fff;border:1px solid #cfd6cf;border-radius:10px;padding:22px 24px;margin:0 0 16px;break-inside:avoid;page-break-inside:avoid}
  header{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #1e4d38;padding-bottom:10px;margin-bottom:12px}
  .biz{font-size:18px;font-weight:800}.sub{color:#5b675f;font-size:12px}.ttl{text-align:right;font-weight:800;letter-spacing:.08em;color:#1e4d38}.ttl span{font-size:12px;letter-spacing:0;font-weight:600}
  .draft{background:#fff4d6;border:1px solid #e6c46b;color:#7a5600;font-weight:700;font-size:12px;text-align:center;padding:4px;border-radius:6px;margin-bottom:10px}
  table{width:100%;border-collapse:collapse}.who th{text-align:left;font-weight:600;color:#5b675f;font-size:12px;padding:3px 8px 3px 0;white-space:nowrap}.who td{padding:3px 12px 3px 0;font-weight:600}
  .amt{margin-top:12px}.amt th{text-align:left;font-size:12px;color:#5b675f;border-bottom:1px solid #cfd6cf;padding:6px 0}.amt td{padding:7px 0;border-bottom:1px dashed #d9dfd9}
  .n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}.th{color:#5b675f;font-size:12px;margin-left:6px}
  tr.t td{font-weight:700;border-top:1px solid #17201a}tr.net td{font-weight:800;font-size:16px;border-top:2px solid #17201a;border-bottom:0;padding-top:10px}tr.note td{color:#9a3b1e;font-size:13px;border-bottom:0}
  footer{margin-top:18px;font-size:12px;color:#5b675f}.sign{display:flex;gap:24px;margin-top:30px}.sign span{flex:1;border-top:1px solid #17201a;padding-top:4px}
  @media (max-width:560px){.ps{padding:16px}.who tr{display:grid;grid-template-columns:auto 1fr}.who th,.who td{padding:2px 6px 2px 0}}
  @page{size:A4;margin:12mm}
  @media print{body{background:#fff;font-size:12px}.bar{display:none}.wrap{padding:0;max-width:none}.ps{border:1px solid #999;border-radius:0;margin:0 0 8mm;padding:12px 16px}.ps:nth-of-type(2n){break-after:page;page-break-after:always}
  header{padding-bottom:6px;margin-bottom:8px}.biz{font-size:16px}.amt{margin-top:8px}.amt td{padding:3px 0}tr.net td{font-size:14px;padding-top:6px}footer{margin-top:10px}.sign{margin-top:22px}}
  </style></head><body><div class="bar"><span>${rows.length === 1 ? `Payslip for ${esc(rows[0].n)}` : `${rows.length} payslips`} · ${esc(P.period)}</span><button onclick="print()">Print / Save as PDF</button></div>
  <div class="wrap">${rows.map(one).join('')}</div><script>if(matchMedia('(pointer:fine)').matches)addEventListener('load',function(){setTimeout(print,300)})<\/script></body></html>`;
  const url = URL.createObjectURL(new Blob([html], { type: 'text/html' }));
  const w = window.open(url, '_blank');
  if (!w) location.href = url;
  setTimeout(() => URL.revokeObjectURL(url), 60000);
}
const payTimers = {};

/* ---------- reports ---------- */
/* Money collected each way over some dates (approved nights and nights waiting for approval, like the reports). */
function payTotals(from, to) {
  const t = { qr: 0, card: 0, grab: 0, cash: 0, sales: 0, banked: 0, nights: 0 };
  for (const [k, d] of Object.entries(NIGHTS)) {
    if (k < from || k > to || !['approved', 'submitted'].includes(d.status)) continue;
    const c = dayCalc(d); t.qr += n0(d.qr); t.card += n0(d.card); t.grab += n0(d.grab); t.cash += c.cashSales; t.sales += c.sales; t.banked += n0(d.banked); t.nights++;
  }
  return t;
}
function payTiles(t, two) {
  const it = [['QR / PromptPay', t.qr], ['Card', t.card], ['Grab', t.grab], ['Cash', t.cash]];
  return `<div class="paytiles${two ? ' two' : ''}">${it.map(([l, v]) => `<div><span>${l}</span><b class="tn">${fmt(v)}</b><i>${t.sales ? Math.round(v / t.sales * 100) : 0}%</i></div>`).join('')}<div class="bank"><span>Taken to the bank</span><b class="tn">${fmt(t.banked)}</b><i>Cash taken from the till to the bank</i></div></div>`;
}
/** A preview column is a number column when its filled cells are all numbers: its heading and cells line up on the right. */
const numCol = (P, i) => { const vs = P.rows.map(r => String(r[i] ?? '')).filter(v => v !== ''); return vs.length > 0 && vs.every(v => /^-?\d+(\.\d+)?$/.test(v)); };
function vReports() {
  const R = UI.rep, rep = REPORTS[R.type];
  const lastM = (() => { const d = dO(TODAY.slice(0, 8) + '01'); d.setUTCDate(0); return [dS(d).slice(0, 8) + '01', dS(d)]; })();
  const quick = [['This month', TODAY.slice(0, 8) + '01', TODAY], ['Last month', ...lastM], ['Last 3 months', addD(TODAY.slice(0, 8) + '01', -62).slice(0, 8) + '01', TODAY], ['Everything', FIRST, TODAY]];
  const P = UI.preview;
  const table = !P ? '<p class="muted">Loading preview…</p>' : P.count === 0 ? '<p class="muted">Nothing in these dates.</p>' :
    `<div class="tbl"><table><thead><tr>${P.head.map((h, i) => `<th class="${numCol(P, i) ? 'n' : ''}">${esc(h)}</th>`).join('')}</tr></thead><tbody>${P.rows.map(r => `<tr>${r.map((v, i) => `<td class="${numCol(P, i) ? 'n' : ''}">${esc(/^-?\d+\.\d\d$/.test(String(v)) ? fmtN(+v) : v)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>${P.count > 8 ? `<p class="muted small" style="margin:10px 0 0">Showing the first 8 rows. The download has all ${P.count}.</p>` : ''}`;
  const href = `/reports/${R.type}.csv?from=${R.from}&to=${R.to}`;
  let body = `<div class="reports">${Object.entries(REPORTS).map(([k, r]) => `<button class="rep" data-act="reptype" data-v="${k}" aria-pressed="${k === R.type}"><span class="ic">${ic(r[2], 19)}</span><b>${r[0]}</b><span>${r[1]}</span></button>`).join('')}</div>
    <section class="card"><div class="card-h"><div><h2>${rep[0]}</h2><div class="muted small">${R.type === 'payroll' ? (PAY ? PAY.period : '') : `${shortD(R.from)} ${R.from.slice(0, 4)} to ${shortD(R.to)} ${R.to.slice(0, 4)}`}${P ? ` · ${P.count} rows` : ''}</div></div><div class="row" style="gap:8px"><a class="btn pri" href="${href.replace('.csv?', '.xlsx?')}" download>${ic('dl', 17)} Download Excel</a><a class="btn" href="${href}" download>CSV</a></div></div>
      ${R.type === 'payroll' ? '' : `<div class="range" style="margin-bottom:14px"><label class="f" for="rf">From<input type="date" id="rf" value="${R.from}" max="${TODAY}" data-rep="from"></label><label class="f" for="rt">To<input type="date" id="rt" value="${R.to}" max="${TODAY}" data-rep="to"></label>
        <div class="chips">${quick.map(([l, f, t]) => `<button data-act="repq" data-f="${f}" data-t="${t}" aria-pressed="${R.from === f && R.to === t}">${l}</button>`).join('')}</div></div>`}
      ${R.type === 'payments' ? (() => { const t = payTotals(R.from, R.to); return `${payTiles(t)}<p class="muted small" style="margin:0 0 12px">${fmt(t.sales)} total sales over ${t.nights} night${t.nights === 1 ? '' : 's'} · approved nights and nights waiting for approval</p>`; })() : ''}
      ${table}</section>`;
  body += `<p class="muted small" style="margin:4px 0 0">Got an updated Excel workbook? <button class="lnk" style="color:var(--s1)" data-act="go" data-v="import">Import a spreadsheet</button></p>`;
  return ['Reports', 'Pick a report and dates, then download it as a formatted Excel file or a plain CSV for the accountant.', body];
}
let prevKey = '';
async function loadPreview() {
  const R = UI.rep, key = `${R.type}|${R.from}|${R.to}`; if (key === prevKey && UI.preview) return; prevKey = key;
  try { UI.preview = await api('GET', `/api/reports/${R.type}/preview?from=${R.from}&to=${R.to}`); if (UI.view === 'reports' && prevKey === key) render(); } catch (e) { toast(e.message); }
}


/* ---------- import from the spreadsheet (owner) ---------- */
const IMPA = {
  new: ['New', 'p-approved', 'Not in the books yet. Will be added.'],
  update: ['Changed', 'p-info', 'Imported before; the spreadsheet now has different figures. Will be updated.'],
  conflict: ['Entered in app', 'p-missing', 'Staff entered this night in the app and the spreadsheet differs. Kept as it is unless you tick it.'],
  same: ['Duplicate', 'p-closed', 'Already in the books with the same figures. Skipped.']
};
function vImport() {
  const S = UI.imp;
  const pick = `<section class="card"><div class="card-h"><div><h2>Upload the spreadsheet</h2><div class="muted small">The bar operations workbook (.xlsx or .xlsm). Each month sheet, like “November 2026”, is read. Salary and template sheets are skipped.</div></div></div>
    <label class="btn pri" style="cursor:pointer">${ic('upl', 17)} ${S && S.busy ? 'Reading…' : 'Choose file'}<input type="file" id="impfile" accept=".xlsx,.xlsm,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel.sheet.macroEnabled.12" hidden ${S && S.busy ? 'disabled' : ''}></label>
    <p class="muted small" style="margin:12px 0 0">Nothing changes until you check the preview and press Import. Nights already in the books with the same figures are skipped, so uploading the same file twice is safe.</p></section>`;
  if (!S || !S.res) return ['Import', 'Bring nights in from the Excel spreadsheet.', pick];
  const R = S.res, C = R.counts, n = S.sel.size;
  const filt = S.filter || 'changes';
  const rows = R.rows.filter(r => filt === 'all' || (filt === 'changes' ? r.action !== 'same' : r.action === filt));
  const chg = r => r.changes.length ? r.changes.slice(0, 4).map(c => `${esc(c.what)} ${fmtN(c.from)} → <b>${fmtN(c.to)}</b>`).join('<br>') + (r.changes.length > 4 ? `<br><span class="muted">+${r.changes.length - 4} more</span>` : '') : '';
  const tr = rows.map(r => { const A = IMPA[r.action]; return `<tr>
    <td>${r.action === 'same' ? '' : `<input type="checkbox" data-impsel="${r.date}" ${S.sel.has(r.date) ? 'checked' : ''} aria-label="Import ${r.date}">`}</td>
    <td><b>${shortD(r.date)}</b> <span class="muted small">${r.date.slice(0, 4)}</span></td>
    <td><span class="pill ${A[1]}" title="${esc(A[2])}">${A[0]}</span>${r.by && r.action === 'conflict' ? `<span class="s2">by ${esc(r.by)}</span>` : ''}</td>
    <td class="n">${fmtN(r.sales)}</td><td class="n">${fmtN(r.expenses)}</td>
    <td class="small">${r.action === 'new' ? '<span class="muted">New night</span>' : r.action === 'same' ? '<span class="muted">No differences</span>' : chg(r)}</td></tr>`; }).join('');
  const tabs = [['changes', `To import (${C.new + C.update + C.conflict})`], ['new', `New (${C.new})`], ['update', `Changed (${C.update})`], ['conflict', `Entered in app (${C.conflict})`], ['same', `Duplicates (${C.same})`], ['all', `All (${R.rows.length})`]];
  const body = pick.replace('<h2>Upload the spreadsheet</h2>', '<h2>Upload a different file</h2>') + `
    <section class="card"><div class="card-h"><div><h2>${esc(R.file)}</h2><div class="muted small">${R.rows.length} nights, ${shortD(R.from)} ${R.from.slice(0, 4)} to ${shortD(R.to)} ${R.to.slice(0, 4)} · sheets: ${R.sheets.map(esc).join(', ')}</div></div>
      <button class="btn pri" data-act="impapply" ${n ? '' : 'disabled'}>${ic('check', 17)} Import ${n} night${n === 1 ? '' : 's'}</button></div>
      <div class="row" style="margin-bottom:12px"><span class="pill p-approved">${C.new} new</span><span class="pill p-info">${C.update} changed</span><span class="pill p-missing">${C.conflict} entered in app, different</span><span class="pill p-closed">${C.same} duplicates skipped</span></div>
      ${C.conflict ? `<div class="banner b-warn" style="margin-bottom:12px"><b>${C.conflict === 1 ? '1 night was entered in the app and differs' : `${C.conflict} nights were entered in the app and differ`} from the spreadsheet.</b> They are kept as they are. Tick one to replace it with the spreadsheet’s figures (expense lines with a receipt photo are kept).</div>` : ''}
      ${R.unknown.length ? `<div class="banner b-info" style="margin-bottom:12px">These rows weren’t recognised and were left out: ${R.unknown.map(esc).join('; ')}</div>` : ''}
      <div class="chips" style="margin-bottom:12px">${tabs.map(([k, l]) => `<button data-act="impfilter" data-v="${k}" aria-pressed="${filt === k}">${l}</button>`).join('')}</div>
      ${rows.length ? `<div class="tbl"><table><thead><tr><th><input type="checkbox" data-impall="1" aria-label="Select all shown"></th><th>Night</th><th>Status</th><th class="n">Sales</th><th class="n">Expenses</th><th>Differences (app → spreadsheet)</th></tr></thead><tbody>${tr}</tbody></table></div>` : '<p class="muted">Nothing in this group.</p>'}</section>`;
  return ['Import', 'Check what will change, then import.', body];
}
async function impUpload(f) {
  UI.imp = { busy: true }; render();
  try {
    const fd = new FormData(); fd.append('file', f, f.name);
    const res = await api('POST', '/api/import/preview', undefined, fd);
    UI.imp = { res, sel: new Set(res.rows.filter(r => r.action === 'new' || r.action === 'update').map(r => r.date)), filter: 'changes' };
  } catch (e) { UI.imp = null; toast(e.message); }
  render();
}

/* ---------- users ---------- */
function vUsers() {
  const rows = USERS.map(u => `<tr><td><div class="row" style="gap:10px;flex-wrap:nowrap"><span class="av sm ${u.role === 'owner' ? 'dk' : ''}">${initials(u.name)}</span><div><b>${esc(u.name)}</b><span class="s2">@${esc(u.username)}</span></div></div></td>
    <td><span class="pill ${u.role === 'owner' ? 'p-info' : u.role === 'manager' ? 'p-lime' : 'p-draft'}">${ROLE[u.role]}</span></td>
    <td>${u.active ? '<span class="pill p-approved">Active</span>' : '<span class="pill p-missing">Turned off</span>'}</td>
    <td class="small">${u.last ? `${shortD(u.last.slice(0, 10))} · ${u.last.slice(11)}` : '<span class="muted">Never</span>'}</td>
    <td class="n">${u.id === ME.id ? '<span class="muted small">You</span>' : `<button class="btn sm" data-act="resetpw" data-id="${u.id}">Reset password</button> <button class="btn sm ghost" data-act="toggleuser" data-id="${u.id}">${u.active ? 'Turn off' : 'Turn on'}</button> <button class="btn sm ghost danger" data-act="deluser" data-id="${u.id}">Remove</button>`}</td></tr>`).join('');
  return ['Users', 'Who can sign in, and what they can see.', `<div class="row between"><div class="row"><span class="pill p-draft">Staff: tonight’s form and their own nights</span><span class="pill p-lime">Manager: approve nights, prepare payroll</span><span class="pill p-info">Owner: everything, reports and users</span></div><button class="btn pri" data-act="adduser">${ic('plus', 17)} Add user</button></div>
    <section class="card"><div class="tbl"><table><thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Last sign-in</th><th></th></tr></thead><tbody>${rows}</tbody></table></div></section>`];
}
function genPw() { const w = ['mango', 'lotus', 'sunset', 'bamboo', 'coral', 'orchid', 'pepper', 'island', 'harbor', 'jasmine', 'papaya', 'lagoon', 'tiger', 'river', 'lantern', 'coconut', 'durian', 'temple', 'monsoon', 'gecko', 'basil', 'ginger', 'lime', 'pearl', 'bridge', 'candle', 'falcon', 'meadow', 'rocket', 'violet', 'walnut', 'canyon', 'breeze', 'copper', 'maple', 'pebble', 'sailor', 'summit', 'thunder', 'willow']; const a = new Uint32Array(4); crypto.getRandomValues(a); return `${w[a[0] % w.length]}-${w[a[1] % w.length]}-${w[a[2] % w.length]}${10 + a[3] % 90}`; }
function addUserModal() {
  modal(`<div class="row between"><h3>Add a user</h3><button class="x" data-act="mclose">✕</button></div>
    <form id="uform" style="display:flex;flex-direction:column;gap:12px">
      <label class="f" for="un">Full name<input type="text" id="un" required maxlength="80" autocomplete="off"></label>
      <label class="f" for="uu">Username<input type="text" id="uu" required maxlength="20" autocapitalize="none" spellcheck="false" autocomplete="off"></label>
      <label class="f" for="ur">Role<select id="ur"><option value="staff">Staff: enters the nightly form</option><option value="manager">Manager: approves nights, prepares payroll</option><option value="owner">Owner: everything</option></select></label>
      <label class="f" for="upw">Password<div class="row" style="flex-wrap:nowrap"><input type="text" id="upw" required minlength="10" value="${genPw()}" autocomplete="off"><button type="button" class="btn sm" data-act="genpw">New</button></div></label>
      <div class="err" id="uerr"></div>
      <div class="row" style="justify-content:flex-end"><button type="button" class="btn ghost" data-act="mclose">Cancel</button><button class="btn pri" type="submit">Create login</button></div></form>`);
  setTimeout(() => document.getElementById('un')?.focus(), 0);
}
function credModal(u, pw, title) {
  modal(`<div class="row between"><h3>${title}</h3><button class="x" data-act="mclose">✕</button></div>
  <p class="muted" style="margin:0">Give these details to ${esc(u.name)}. The password is shown only now.</p>
  <div class="cred"><span>Address: <code>${esc(location.origin)}</code></span><span>Username: <code>${esc(u.username)}</code></span><span>Password: <code>${esc(pw)}</code></span></div>
  <div class="row" style="justify-content:flex-end"><button class="btn" id="cpcred">Copy</button><button class="btn pri" data-act="mclose">Done</button></div>`);
  document.getElementById('cpcred').onclick = async () => { try { await navigator.clipboard.writeText(`${CFG.app || 'MFD Books'}\n${location.origin}\nUsername: ${u.username}\nPassword: ${pw}`); toast('Copied'); } catch (e) { toast('Copy isn’t allowed here. Write them down instead.'); } };
}
function myPwModal() {
  modal(`<div class="row between"><h3>Change your password</h3><button class="x" data-act="mclose">✕</button></div>
    <form id="pwform" style="display:flex;flex-direction:column;gap:12px">
      <label class="f" for="pc">Current password<input type="password" id="pc" required autocomplete="current-password"></label>
      <label class="f" for="pn">New password <span class="muted xs" style="font-weight:400">at least 10 characters, e.g. three words like mango-harbor-lotus</span><input type="password" id="pn" required minlength="10" autocomplete="new-password"></label>
      <div class="err" id="pwerr"></div>
      <div class="row" style="justify-content:flex-end"><button type="button" class="btn ghost" data-act="mclose">Cancel</button><button class="btn pri" type="submit">Change password</button></div></form>`);
}

/* ---------- events ---------- */
document.addEventListener('submit', e => {
  e.preventDefault(); const f = e.target;
  if (f.id === 'loginForm') return doLogin();
  if (f.id === 'uform') return act(async () => {
    const er = document.getElementById('uerr'); er.textContent = '';
    try {
      const r = await api('POST', '/api/users', { name: document.getElementById('un').value.trim(), username: document.getElementById('uu').value.trim(), role: document.getElementById('ur').value, password: document.getElementById('upw').value });
      USERS = r.users; const pw = document.getElementById('upw').value; if (UI.view === 'users') render(); credModal(r.user, pw, 'Login created');
    } catch (x) { er.textContent = x.message; }
  });
  if (f.id === 'pwform') return act(async () => {
    const er = document.getElementById('pwerr');
    try { await api('POST', '/api/me/password', { current: document.getElementById('pc').value, password: document.getElementById('pn').value }); closeModal(); toast('Password changed'); } catch (x) { er.textContent = x.message; }
  });
  if (f.id === 'payadd') return act(async () => {
    const P = PV(), r = await api('POST', '/api/payroll/lines', { period: P.id, name: document.getElementById('pa-n').value.trim(), position: document.getElementById('pa-p').value.trim(), monthly: Number(document.getElementById('pa-m').value) });
    if (P.id === PAY.id) PAY = r.payroll; else UI.payView = r.payroll; render(); toast('Added to payroll');
  });
});
/* ---------- month picker: ‹ [Month ▾] › with a searchable list ---------- */
const MONFULL = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
function monthPick(ym) {
  const i = MONTHS.indexOf(ym), prev = MONTHS[i - 1], next = MONTHS[i + 1], cur = TODAY.slice(0, 7);
  const nav = (m, lab, ch) => `<button class="iconbtn mp-nav" data-act="month" data-v="${m || ''}" aria-label="${lab}"${m ? '' : ' disabled'}>${ch}</button>`;
  return `<div class="mpick">${nav(prev, 'Previous month', '‹')}<button class="mp-btn" data-act="mpopen" aria-haspopup="listbox" aria-expanded="false"><span>${MONFULL[+ym.slice(5) - 1]} ${ym.slice(0, 4)}</span><span class="car" aria-hidden="true">▾</span></button>${nav(next, 'Next month', '›')}${ym !== cur && MONTHS.includes(cur) ? `<button class="btn sm ghost" data-act="month" data-v="${cur}">This month</button>` : ''}</div>`;
}
function monthState(m) {
  if (!Object.keys(NIGHTS).some(k => k.startsWith(m))) return ['none', 'No entries'];
  const a = monthAgg(m, m === TODAY.slice(0, 7) ? +TODAY.slice(8) : undefined);
  if (a.pending.length) return ['warn', `${a.pending.length} waiting`];
  if (a.missing.length) return ['crit', `${a.missing.length} missing`];
  return ['good', 'Complete'];
}
function closeMonthPop() { document.querySelector('.mpop')?.remove(); document.querySelector('.mp-btn')?.setAttribute('aria-expanded', 'false'); }
function openMonthPop(btn) {
  if (document.querySelector('.mpop')) return closeMonthPop();
  const years = {}; for (const m of [...MONTHS].reverse()) (years[m.slice(0, 4)] ||= []).push(m);
  const rows = Object.entries(years).sort((a, b) => b[0] - a[0]).map(([y, ms]) => `<div class="mp-y" data-y="${y}">${y}</div>` + ms.map(m => {
    const [st, t] = monthState(m), a = st === 'none' ? null : monthAgg(m), mo = +m.slice(5) - 1;
    return `<button class="mp-row${m === UI.month ? ' on' : ''}${st === 'none' ? ' mp-nil' : ''}" role="option" aria-selected="${m === UI.month}" data-act="month" data-v="${m}" data-y="${y}" data-k="${MONFULL[mo].toLowerCase()} ${y} ${y.slice(2)} ${String(mo + 1).padStart(2, '0')} ${mo + 1}" title="${t}"><i class="mp-dot d-${st}"></i><span class="mp-m">${MONFULL[mo]}</span><span class="mp-s tn">${a ? fmt(a.sales) : '—'}</span></button>`;
  }).join('')).join('');
  const pop = document.createElement('div'); pop.className = 'mpop';
  pop.innerHTML = `<div class="mp-q"><input type="search" placeholder="Search month… e.g. feb 23" aria-label="Search month" autocomplete="off"></div><div class="mp-list" role="listbox">${rows}<p class="mp-none muted small" hidden>No month matches.</p></div><div class="mp-key"><span><i class="mp-dot d-good"></i>Complete</span><span><i class="mp-dot d-warn"></i>Waiting</span><span><i class="mp-dot d-crit"></i>Missing nights</span></div>`;
  btn.parentElement.appendChild(pop); btn.setAttribute('aria-expanded', 'true');
  const q = pop.querySelector('input'), list = pop.querySelector('.mp-list');
  q.addEventListener('input', () => {
    const ts = q.value.toLowerCase().replace(/[\/,.-]/g, ' ').split(/\s+/).filter(Boolean); let any = false;
    pop.querySelectorAll('.mp-row').forEach(r => { const ks = r.dataset.k.split(' '); const ok = ts.every(t => ks.some(k => k.startsWith(t))); r.hidden = !ok; any ||= ok; });
    pop.querySelectorAll('.mp-y').forEach(h => { h.hidden = !pop.querySelector(`.mp-row[data-y="${h.dataset.y}"]:not([hidden])`); });
    pop.querySelector('.mp-none').hidden = any; list.scrollTop = 0;
  });
  q.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); pop.querySelector('.mp-row:not([hidden])')?.click(); } });
  const on = pop.querySelector('.mp-row.on'); if (on) list.scrollTop = Math.max(0, on.offsetTop - list.offsetTop - list.clientHeight / 2 + on.offsetHeight / 2);
  if (matchMedia('(hover:hover) and (pointer:fine)').matches) q.focus({ preventScroll: true });
}
document.addEventListener('click', e => { if (!e.target.closest('.mpop, .mp-btn')) closeMonthPop(); }, true);
document.addEventListener('keydown', e => { if (e.key === 'Escape' && document.querySelector('.mpop')) { closeMonthPop(); document.querySelector('.mp-btn')?.focus(); } });
document.addEventListener('click', e => {
  const b = e.target.closest('[data-act]'); if (!b) return; const a = b.dataset.act, v = b.dataset.v, d = NIGHTS[UI.date];
  if (a === 'mclose') { if (e.target === b || b.tagName === 'BUTTON') closeModal(); return; }
  switch (a) {
    case 'showpw': { const p = document.getElementById('lp'); p.type = p.type === 'password' ? 'text' : 'password'; b.textContent = p.type === 'password' ? 'Show' : 'Hide'; return; }
    case 'logout': return act(async () => { await saveNow(); const r = await api('POST', '/logout'); setCsrf(r.csrf); ME = null; render(); });
    case 'mypw': return myPwModal();
    case 'sysupdate': return act(async () => { b.disabled = true; b.textContent = 'Applying…'; await api('POST', '/api/system/update'); await reload(); toast('Update applied'); });
    case 'lang': UI.lang = v; try { localStorage.setItem('mfd-lang', v); } catch (x) {} break;
    case 'go': UI.view = v; if (v === 'night') UI.date = TODAY; window.scrollTo(0, 0); break;
    case 'mpopen': return openMonthPop(b);
    case 'ieyear': if (!v) return; UI.ieYear = v; UI.view = 'ie'; window.scrollTo(0, 0); break;
    case 'iemonth': UI.month = v; UI.view = 'dash'; window.scrollTo(0, 0); break;
    case 'entview': UI.entView = v; UI.calSel = null; try { localStorage.setItem('books-entview', v); } catch (x) {} break;
    case 'calmode': UI.calMode = v; break;
    case 'calday': { const d0 = NIGHTS[v]; if (d0 && !matchMedia('(max-width:620px)').matches) { if (SAVE.dirty) saveNow(); UI.date = v; UI.view = 'entry'; window.scrollTo(0, 0); break; } UI.calSel = UI.calSel === v ? null : v; break; }
    case 'month': if (!v) return; closeMonthPop(); UI.month = v; break;
    case 'open': if (SAVE.dirty) { saveNow(); } UI.date = v; UI.view = (ME.role === 'staff' && v === TODAY && NIGHTS[v]?.status === 'draft') ? 'night' : 'entry'; window.scrollTo(0, 0); break;
    case 'startday': NIGHTS[v] = newDay(v); UI.date = v; UI.view = 'entry'; break;
    case 'closeday': return act(async () => { const r = await api('POST', `/api/nights/${v}/close`); NIGHTS[v] = r.night; toast('Marked as closed'); await reload(); });
    case 'unclose': return act(async () => { await api('DELETE', `/api/nights/${UI.date}`); delete NIGHTS[UI.date]; UI.view = 'entries'; await reload(); });
    case 'addline': d.exp.push({ id: uid(), cat: 'othercost', amt: null, note: '', paid: 'till', receipt: false }); queueSave(); break;
    case 'delline': d.exp = d.exp.filter(l => l.id !== b.dataset.id); queueSave(); break;
    case 'submit': return act(async () => {
      const c = dayCalc(d);
      if (c.sales <= 0) return toast(th() ? 'ขั้นตอนที่ 1: ใส่ยอดขายอย่างน้อยหนึ่งรายการ' : 'Step 1: enter at least one sale.');
      if (d.float == null) { document.getElementById('f-float')?.focus(); return toast(th() ? 'ขั้นตอนที่ 4: ใส่เงินทอนตั้งต้น' : 'Step 4: enter the opening float.'); }
      if (d.counted == null || d.counted === '') { document.getElementById('f-counted')?.focus(); return toast(th() ? 'ขั้นตอนที่ 4: นับเงินสดก่อนส่ง' : 'Step 4: count the cash before sending.'); }
      b.disabled = true; await saveNow(); const r = await api('POST', `/api/nights/${UI.date}/submit`); NIGHTS[UI.date] = r.night; toast(th() ? `ส่งให้ ${MGR()} แล้ว` : `Sent to ${MGR()}`); window.scrollTo(0, 0); render();
    });
    case 'sendback': return act(async () => { await saveNow(); await api('POST', `/api/nights/${UI.date}/send-back`); toast('Sent back'); await reload(); });
    case 'approve': return act(async () => { await saveNow(); await api('POST', `/api/nights/${UI.date}/approve`); toast('Approved and locked'); await reload(); });
    case 'reopen': return confirmModal('Reopen this night?', 'It goes back to “Waiting for approval” so it can be changed.', 'Reopen', async () => { await api('POST', `/api/nights/${UI.date}/reopen`); await reload(); });
    case 'payapprove': { const P = PV(); return confirmModal('Approve payroll?', `Net pay for ${P.period} comes to ${fmt(P.rows.reduce((s, r) => s + payCalc(r).pay, 0))}.`, 'Approve', async () => { const r = await api('POST', '/api/payroll/approve', { period: P.id }); UI.payList = undefined; UI.payView = P.id === PAY.id ? null : r.payroll; await reload(); toast('Payroll approved'); }); }
    case 'payreopen': { const P = PV(); return confirmModal('Reopen payroll?', `${P.period} will be unlocked so you can correct it. Its pay stops counting in the books until you approve it again.`, 'Reopen', async () => { const r = await api('POST', `/api/payroll/periods/${P.id}/reopen`); UI.payList = undefined; UI.payView = P.id === PAY.id ? null : r.payroll; await reload(); toast('Payroll reopened'); }); }
    case 'paystart': return confirmModal('Start the next pay period?', 'Everyone on payroll is copied in with days off, fines and deductions set to zero.', 'Start', async () => { const r = await api('POST', '/api/payroll/start'); PAY = r.payroll; UI.payList = undefined; UI.payView = null; render(); });
    case 'payrm': { const P = PV(), r = P.rows.find(x => String(x.id) === b.dataset.id); return confirmModal(`Remove ${esc(r.n)} from payroll?`, 'They won’t be included in this or future pay periods.', 'Remove', async () => { const x = await api('DELETE', `/api/payroll/lines/${r.id}`); if (P.id === PAY.id) PAY = x.payroll; else UI.payView = x.payroll; render(); }); }
    case 'slip': return slip(b.dataset.id);
    case 'slipprint': { const P = PV(); return printSlips(P.rows.filter(r => String(r.id) === b.dataset.id), P); }
    case 'payprint': { const P = PV(); return printSlips(P.rows, P); }
    case 'slipimg': { const P = PV(); return slipDownload(P.rows.find(r => String(r.id) === b.dataset.id), P); }
    case 'slipshare': { const P = PV(); return slipShare(P.rows.find(r => String(r.id) === b.dataset.id), P); }
    case 'paycur': UI.payView = null; break;
    case 'reptype': UI.rep.type = v; UI.preview = null; break;
    case 'paysum': UI.rep = { type: 'payments', from: b.dataset.f, to: b.dataset.t }; UI.preview = null; UI.view = 'reports'; window.scrollTo(0, 0); break;
    case 'repq': UI.rep.from = b.dataset.f; UI.rep.to = b.dataset.t; UI.preview = null; break;
    case 'impfilter': UI.imp.filter = v; break;
    case 'impapply': { const S = UI.imp, n = S.sel.size; const rep = S.res.rows.filter(r => r.action === 'conflict' && S.sel.has(r.date)).length;
      return confirmModal(`Import ${n} night${n === 1 ? '' : 's'}?`, `New nights are added and changed ones updated with the spreadsheet’s figures${rep ? `, and ${rep} night${rep === 1 ? '' : 's'} entered in the app will be replaced` : ''}. Imported nights are marked approved.`, 'Import', async () => {
        const r = await api('POST', '/api/import/apply', { token: S.res.token, dates: [...S.sel] });
        UI.imp = null; await reload(); toast(`Imported: ${r.added} added, ${r.updated + r.replaced} updated`); }); }
    case 'adduser': if (ME.role !== 'owner') return; return addUserModal();
    case 'genpw': document.getElementById('upw').value = genPw(); return;
    case 'resetpw': { const u = USERS.find(x => String(x.id) === b.dataset.id); return confirmModal(`Reset ${esc(u.name)}’s password?`, 'Their old password stops working straight away.', 'Reset', async () => { const r = await api('POST', `/api/users/${u.id}/reset`); credModal(r.user, r.password, 'New password'); }); }
    case 'toggleuser': return act(async () => { const r = await api('POST', `/api/users/${b.dataset.id}/toggle`); USERS = r.users; render(); });
    case 'deluser': { const u = USERS.find(x => String(x.id) === b.dataset.id); return confirmModal(`Remove ${esc(u.name)}?`, 'Their login is deleted. The nights they entered stay in the books.', 'Remove', async () => { const r = await api('DELETE', `/api/users/${u.id}`); USERS = r.users; render(); }); }
    default: return;
  }
  render();
});
document.addEventListener('input', e => {
  const el = e.target, d = NIGHTS[UI.date];
  if (el.dataset.f && d && canEdit(d)) {
    const f = el.dataset.f, val = el.type === 'number' ? (el.value === '' ? null : Number(el.value)) : el.value;
    if (f === 'inc') { d.inc[el.dataset.k] = val; if (el.dataset.k === (CFG.commFrom || 'staff')) { const al = d.exp.find(l => l.auto); if (al) { al.amt = Math.round(n0(val) * CFG.commRate); const ai = document.getElementById('amt-' + al.id); if (ai) ai.value = al.amt || ''; } } }
    else d[f] = val;
    upd(); queueSave(); return;
  }
  if (el.dataset.lf && d && canEdit(d)) { const l = d.exp.find(x => x.id === el.dataset.id); if (!l) return; if (el.dataset.lf === 'amt') { l.amt = el.value === '' ? null : Number(el.value); l.auto = false; } else if (el.dataset.lf === 'note') l.note = el.value; upd(); queueSave(); return; }
  if (el.dataset.pn !== undefined && PAY) {
    const r = PV().rows.find(x => String(x.id) === el.dataset.id); r.note = el.value;
    const k = r.id + 'note'; clearTimeout(payTimers[k]); payTimers[k] = setTimeout(() => act(() => api('PATCH', `/api/payroll/lines/${r.id}`, { field: 'note', value: r.note })), 700); return;
  }
  if (el.dataset.pmsg !== undefined && PAY) {
    const P = PV(); P.message = el.value; clearTimeout(payTimers.msg); payTimers.msg = setTimeout(() => act(() => api('PATCH', '/api/payroll/message', { message: P.message, period: P.id })), 700); return;
  }
  if (el.dataset.pf && PAY) {
    const r = PV().rows.find(x => String(x.id) === el.dataset.id), f = el.dataset.pf; r[f] = el.value === '' ? 0 : Number(el.value); const p = payCalc(r);
    document.getElementById('pg-' + r.id).textContent = fmtN(p.gross); document.getElementById('pp-' + r.id).innerHTML = `<b>${fmtN(p.pay)}</b>`; document.getElementById('pf-' + r.id).innerHTML = p.carry > 0 ? `<span class="pill p-missing">${fmt(p.carry)} to next pay</span>` : '';
    let tg = 0, tp = 0; PV().rows.forEach(x => { const q = payCalc(x); tg += q.gross; tp += q.pay; }); document.getElementById('pg-t').textContent = fmtN(tg); document.getElementById('pp-t').textContent = fmtN(tp);
    const k = r.id + f; clearTimeout(payTimers[k]); payTimers[k] = setTimeout(() => act(() => api('PATCH', `/api/payroll/lines/${r.id}`, { field: f, value: r[f] })), 600); return;
  }
  if (el.id === 'un') { const uu = document.getElementById('uu'); if (!uu.dataset.touched) uu.value = el.value.toLowerCase().replace(/[^a-z0-9]+/g, ''); }
  if (el.id === 'uu') el.dataset.touched = '1';
});
document.addEventListener('change', e => {
  const el = e.target, d = NIGHTS[UI.date];
  if (el.dataset.lf && d && (el.dataset.lf === 'cat' || el.dataset.lf === 'paid')) { const l = d.exp.find(x => x.id === el.dataset.id); l[el.dataset.lf] = el.value; queueSave(); render(); return; }
  if (el.dataset.rcpt && d) {
    const f = el.files && el.files[0]; if (!f) return; const id = el.dataset.rcpt, date = UI.date;
    return act(async () => {
      toast(th() ? 'กำลังอัปโหลด…' : 'Uploading receipt…'); await saveNow();
      const fd = new FormData(); fd.append('photo', await shrink(f), 'receipt.jpg');
      const r = await api('POST', `/api/nights/${date}/expenses/${id}/receipt`, undefined, fd);
      const cur = NIGHTS[date]; const srv = Object.fromEntries(r.night.exp.map(l => [l.id, l.receipt])); cur.exp.forEach(l => { if (typeof srv[l.id] === 'string') l.receipt = srv[l.id]; });
      render(); toast(th() ? 'แนบใบเสร็จแล้ว' : 'Receipt added');
    });
  }
  if (el.dataset.paypick !== undefined) { const id = Number(el.value); if (id === PAY.id) { UI.payView = null; render(); return; }
    api('GET', `/api/payroll/periods/${id}`).then(r => { UI.payView = r.payroll; render(); }).catch(e => toast(e.message)); return; }
  if (el.id === 'impfile') { const f = el.files && el.files[0]; if (f) impUpload(f); return; }
  if (el.dataset.impsel && UI.imp) { el.checked ? UI.imp.sel.add(el.dataset.impsel) : UI.imp.sel.delete(el.dataset.impsel); render(); return; }
  if (el.dataset.impall && UI.imp) { document.querySelectorAll('[data-impsel]').forEach(c => { el.checked ? UI.imp.sel.add(c.dataset.impsel) : UI.imp.sel.delete(c.dataset.impsel); }); render(); return; }
  if (el.dataset.rep) { const v = el.value; if (!v) return; UI.rep[el.dataset.rep] = v; if (UI.rep.from > UI.rep.to) { if (el.dataset.rep === 'from') UI.rep.to = v; else UI.rep.from = v; } UI.preview = null; render(); }
});
/* Phone photos are large; shrink to ~1600px JPEG before upload. */
function shrink(file) {
  return new Promise(res => {
    if (!/^image\//.test(file.type)) return res(file);
    const img = new Image(), url = URL.createObjectURL(file);
    img.onload = () => { const s = Math.min(1, 1600 / Math.max(img.width, img.height)), c = document.createElement('canvas'); c.width = Math.round(img.width * s); c.height = Math.round(img.height * s); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url); c.toBlob(b => res(b || file), 'image/jpeg', 0.82); };
    img.onerror = () => { URL.revokeObjectURL(url); res(file); }; img.src = url;
  });
}
window.addEventListener('beforeunload', e => { if (SAVE.state === 'saving' || SAVE.busy) { saveNow(); e.preventDefault(); e.returnValue = ''; } });
let rz; window.addEventListener('resize', () => { clearTimeout(rz); rz = setTimeout(() => { if (UI.view === 'dash' && ME) drawCash(); }, 150); });

load().then(() => { if (ME) UI.view = homeView(); render(); }).catch(e => { document.getElementById('app').innerHTML = `<div class="login"><div class="banner b-crit">${esc(e.message)}</div></div>`; });
})();
