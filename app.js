/* FavorBank UI  (js/app.js) - talks to data only through API.call() */
const $ = (s, r = document) => r.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const ft = n => Number(n).toFixed(2);
const when = d => new Date(d).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
const CATS = ['All', 'Tutoring', 'Home', 'Tech', 'Creative', 'Care', 'Other'];
const S = { user: null, view: 'market', filter: 'All', q: '', mode: 'login', shown: 0 };

function toast(msg, kind = '') {
  const t = document.createElement('div'); t.className = 'toast ' + kind; t.textContent = msg;
  $('#toasts').append(t); setTimeout(() => t.remove(), 4500);
}
async function run(fn, ok) {
  try { const r = await fn(); if (ok) toast(ok); return r ?? true; }
  catch (e) { toast((e.code && !String(e.code).includes('VAL') ? e.code + ': ' : '') + e.message, 'err'); return null; }
}

/* ---------- boot / auth ---------- */
async function boot() {
  S.user = await API.call('session');
  $('#auth').hidden = !!S.user; $('#app').hidden = !S.user;
  if (S.user) { $('#adminNav').hidden = S.user.role !== 'admin'; go(S.view === 'admin' && S.user.role !== 'admin' ? 'market' : S.view); }
}
function setMode(m) {
  S.mode = m;
  document.querySelectorAll('.tabs button').forEach(b => b.classList.toggle('on', b.dataset.mode === m));
  $('.reg-only').hidden = m !== 'register';
  $('#authSubmit').textContent = m === 'register' ? 'Create account and get 3 FT' : 'Sign in';
}
$('#authForm').addEventListener('submit', async e => {
  e.preventDefault();
  const d = Object.fromEntries(new FormData(e.target));
  if (await run(() => API.call(S.mode, d), S.mode === 'register' ? 'Welcome! 3 FT sign-up bonus added.' : '')) { S.view = 'market'; boot(); }
});

/* ---------- navigation + wallet ---------- */
function go(v) {
  S.view = v;
  document.querySelectorAll('#nav button').forEach(b => b.classList.toggle('on', b.dataset.v === v));
  ({ market: renderMarket, bookings: renderBookings, ledger: renderLedger, profile: renderProfile, admin: renderAdmin })[v]();
  refreshWallet();
}
async function refreshWallet() {
  const p = await API.call('profile'); const target = p.balance, from = S.shown, t0 = performance.now();
  $('#escBal').textContent = ft(p.escrow);
  if (from !== target) $('.wallet').classList.add('pulse');
  setTimeout(() => $('.wallet').classList.remove('pulse'), 650);
  (function tick(t) {                                   // count-up animation
    const k = Math.min(1, (t - t0) / 500); $('#bal').textContent = ft(from + (target - from) * k);
    if (k < 1) requestAnimationFrame(tick); else S.shown = target;
  })(t0);
}
const show = html => { $('#view').innerHTML = html; };

/* ---------- marketplace (FRD Step 3-4) ---------- */
async function renderMarket() {
  const all = await API.call('listings');
  const list = all.filter(l => (S.filter === 'All' || l.category === S.filter) && (l.title + l.description + l.owner_name).toLowerCase().includes(S.q.toLowerCase()));
  show(`<h2>Offers near you</h2>
  <p class="hint">Every offer has a fixed price. 1 hour of labor = 1 FT.</p>
  <div class="bar"><input id="search" type="search" placeholder="Search skills or people" value="${esc(S.q)}" aria-label="Search offers">
    <button class="btn primary" data-act="newlisting">Create an offer</button></div>
  <div class="bar">${CATS.map(c => `<button class="chip ${c === S.filter ? 'on' : ''}" data-act="filter" data-c="${c}">${c}</button>`).join('')}</div>
  <div class="grid">${list.map(l => {
    const own = l.owner_id === S.user.user_id;
    return `<article class="card listing"><div class="meta"><span class="tag">${esc(l.category)}</span><span>${l.hours} hr</span></div>
    <h3>${esc(l.title)}</h3><p>${esc(l.description)}</p>
    <div class="meta"><span>by ${esc(l.owner_name)}</span><span class="price">${ft(l.price)} FT</span></div>
    <button class="btn ${own ? 'ghost' : 'primary'}" data-act="book" data-id="${l.listing_id}" data-p="${l.price}" ${own ? 'disabled' : ''}>${own ? 'Your offer' : 'Book this favor'}</button></article>`;
  }).join('') || ''}</div>${list.length ? '' : '<div class="empty">No offers match. Try another category or create the first one.</div>'}`);
  const s = $('#search'); s?.addEventListener('input', e => { S.q = e.target.value; renderMarket().then(() => { const n = $('#search'); n.focus(); n.setSelectionRange(S.q.length, S.q.length); }); });
}

/* ---------- bookings, escrow, completion, dispute (FRD Step 5-7) ---------- */
async function renderBookings() {
  const tx = await API.call('transactions');
  show(`<h2>My bookings</h2><p class="hint">Tokens stay in escrow until both of you confirm the favor is done.</p><div class="stack" style="margin-top:1rem">
  ${tx.map(t => {
    const mine = t.my_role === 'Consumer' ? t.consumer_confirmed : t.provider_confirmed, open = t.status === 'ESCROW_LOCKED';
    const steps = [['Escrow locked', true], ['Provider confirmed', t.provider_confirmed], ['Consumer confirmed', t.consumer_confirmed], ['Released', t.status === 'COMPLETED']];
    return `<article class="card txn"><header><div><h3>${esc(t.title)}</h3><div class="ref">${t.txn_ref} · ${when(t.created_at)} · You are the ${t.my_role.toLowerCase()}</div>
      <div class="ref">${esc(t.consumer_name)} pays ${esc(t.provider_name)}</div></div>
      <div><span class="price">${ft(t.amount)} FT</span> <span class="badge ${t.status}">${t.status.replace('_', ' ')}</span></div></header>
      <div class="steps">${steps.map(([n, d]) => `<span class="${d ? 'done' : ''}">${d ? '✓ ' : ''}${n}</span>`).join('')}</div>
      ${t.status === 'DISPUTED' ? '<div class="banner">Transaction disputed. Escrow is frozen pending administrator review.</div>' : ''}
      ${t.status === 'REFUNDED' ? '<div class="banner">Admin refunded the escrow to the consumer.</div>' : ''}
      ${open ? `<div class="actions"><button class="btn primary" data-act="confirm" data-id="${t.txn_id}" ${mine ? 'disabled' : ''}>${mine ? 'You confirmed' : 'Mark as complete'}</button>
      <button class="btn warn" data-act="dispute" data-id="${t.txn_id}">Flag a dispute</button></div>` : ''}</article>`;
  }).join('') || '<div class="empty">No bookings yet. Browse the marketplace and book your first favor.</div>'}</div>`);
}

/* ---------- ledger (BR-FB-04 / BR-FB-10) ---------- */
async function renderLedger() {
  const rows = await API.call('ledger');
  show(`<h2>Ledger</h2><p class="hint">Your balance is calculated from these entries. Every movement has a matching debit and credit.</p>
  <div class="card scroll" style="margin-top:1rem"><table><thead><tr><th>#</th><th>Date</th><th>Reference</th><th>Debit (from)</th><th>Credit (to)</th><th>Amount</th><th>Note</th></tr></thead><tbody>
  ${rows.map(e => `<tr><td>${e.entry_id}</td><td>${when(e.created_at)}</td><td>${esc(e.txn_ref)}</td><td>${esc(e.debit)}</td><td>${esc(e.credit)}</td><td><b>${ft(e.amount)} FT</b></td><td>${esc(e.note)}</td></tr>`).join('')}
  </tbody></table></div>`);
}

/* ---------- profile (FRD Step 2) ---------- */
async function renderProfile() {
  const p = await API.call('profile');
  show(`<h2>${esc(p.name)}</h2><p class="hint">${esc(p.email)} · Rating: ${p.rating_score ?? 'not rated yet'}</p>
  <div class="profile" style="margin-top:1rem"><div class="card"><h3>Skills</h3>
    <div class="skills">${p.skills.map(s => `<span class="tag">${esc(s)}</span>`).join('') || '<span class="hint">No skills added yet.</span>'}</div>
    <form id="skillForm" class="inline"><input name="skill" placeholder="Add a skill" maxlength="30" aria-label="Skill"><button class="btn primary">Add</button></form>
    <h3 style="margin-top:1.25rem">Badges</h3><div class="badges">${p.badges.map(b => `<span class="badge">${b}</span>`).join('')}</div></div>
  <div class="card"><h3>Completed favors</h3>${p.history.length ? `<table><tbody>${p.history.map(t => `<tr><td>${esc(t.title)}</td><td>${t.my_role}</td><td>${ft(t.amount)} FT</td><td>${when(t.created_at)}</td></tr>`).join('')}</tbody></table>` : '<div class="empty">Completed favors will show up here.</div>'}</div></div>`);
  $('#skillForm').addEventListener('submit', async e => { e.preventDefault(); await run(() => API.call('addSkill', Object.fromEntries(new FormData(e.target)))); renderProfile(); });
}

/* ---------- admin dispute review (FRD Step 8) ---------- */
async function renderAdmin() {
  const d = await run(() => API.call('disputes')) || [];
  show(`<h2>Dispute review</h2><p class="hint">Release the escrow to the provider, or refund it to the consumer.</p><div class="stack" style="margin-top:1rem">
  ${d.map(t => `<article class="card txn"><header><div><h3>${esc(t.title)}</h3><div class="ref">${t.txn_ref} · ${esc(t.consumer_name)} → ${esc(t.provider_name)}</div></div><span class="price">${ft(t.amount)} FT</span></header>
  <div class="actions"><button class="btn primary" data-act="resolve" data-id="${t.txn_id}" data-d="release">Release to provider</button>
  <button class="btn warn" data-act="resolve" data-id="${t.txn_id}" data-d="refund">Refund consumer</button></div></article>`).join('') || '<div class="empty">No open disputes.</div>'}</div>`);
}

/* ---------- click handling ---------- */
document.addEventListener('click', async e => {
  const b = e.target.closest('[data-act]'); if (!b) return;
  const { act, id } = b.dataset;
  if (act === 'tab') setMode(b.dataset.mode);
  else if (act === 'demo') { const f = $('#authForm'); setMode('login'); f.email.value = b.dataset.e; f.password.value = b.dataset.e.startsWith('admin') ? 'admin123' : 'demo123'; }
  else if (act === 'go') go(b.dataset.v);
  else if (act === 'logout') { await API.call('logout'); S.shown = 0; boot(); }
  else if (act === 'filter') { S.filter = b.dataset.c; renderMarket(); }
  else if (act === 'newlisting') $('#listingDlg').showModal();
  else if (act === 'closeDlg') $('#listingDlg').close();
  else if (act === 'book') {
    if (!confirm(`Lock ${ft(b.dataset.p)} FT in escrow for this favor?`)) return;
    const r = await run(() => API.call('book', { listing_id: id }));
    if (r) { toast(`Booked ${r.transaction_ref}. ${ft(r.escrow_amount)} FT is in escrow.`); go('bookings'); }
  }
  else if (act === 'confirm') { const r = await run(() => API.call('confirm', { txn_id: id })); if (r) toast(r.message); go('bookings'); }
  else if (act === 'dispute') {
    if (!confirm('Flag this transaction as disputed? Escrow will be frozen until an admin reviews it.')) return;
    const r = await run(() => API.call('dispute', { txn_id: id })); if (r) toast(r.message); go('bookings');
  }
  else if (act === 'resolve') { await run(() => API.call('resolve', { txn_id: id, decision: b.dataset.d }), 'Dispute resolved.'); go('admin'); }
});

/* ---------- create offer dialog ---------- */
$('#listingForm [name=hours]').addEventListener('input', e => { $('#priceHint').textContent = ft(e.target.value || 0) + ' FT'; });
$('#listingForm').addEventListener('submit', async e => {
  const d = Object.fromEntries(new FormData(e.target));
  if (await run(() => API.call('createListing', d), 'Offer published.')) { e.target.reset(); $('#priceHint').textContent = '1.00 FT'; go('market'); }
});

setMode('login'); boot();
