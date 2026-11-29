/* ==========================================================
   FavorBank data layer  (js/api.js)
   All UI code talks to the data ONLY through API.call(action, payload).

   MODE 1 (default, USE_BACKEND:false): runs in the browser using localStorage.
   MODE 2 (USE_BACKEND:true): every action is POSTed as JSON to
          BASE_URL + action + '.php'  (your PHP files that read/write MySQL in phpMyAdmin).
   Expected PHP reply:  { "status":"OK", "data": ... }
   or on failure:       { "status":"FAILED", "error_code":"ERR-FB-101", "message":"..." }
   ========================================================== */
const CONFIG = { USE_BACKEND: true, BASE_URL: 'php/' };
const DB_KEY = 'favorbank_db_v1';

/* Error catalogue from the FRD (Exception & Error Handling Matrix) */
const ERR = {
  101: 'Insufficient Favor Tokens. You cannot book this favor with your current balance.',
  102: 'You are not authorized to perform this transaction.',
  103: 'Transaction could not be completed. Please try again.',
  104: 'Both parties must confirm completion before tokens can be released.',
  105: 'Transaction disputed. Escrow is frozen pending administrator review.',
  106: 'Escrowed Favor Tokens cannot be spent or transferred while this transaction is pending or disputed.'
};
function fail(code, msg) {
  const e = new Error(msg || ERR[code]);
  e.code = typeof code === 'number' ? 'ERR-FB-' + code : code;
  throw e;
}

const API = {
  async call(action, payload = {}) {
    if (CONFIG.USE_BACKEND) {
      const res = await fetch(CONFIG.BASE_URL + action + '.php', {
        method: 'POST', credentials: 'include',
        headers: { 'Content-Type': 'application/json', 'X-Device-ID': deviceId() },
        body: JSON.stringify(payload)
      });
      const json = await res.json();
      if (!res.ok || json.status === 'FAILED') {
        const e = new Error(json.message || 'Request failed'); e.code = json.error_code; throw e;
      }
      return json.data;
    }
    const db = load();
    try { const out = Local[action](db, payload); save(db); return JSON.parse(JSON.stringify(out ?? null)); }
    catch (e) { save(db); throw e; }   // keep audit logs even when an action fails
  }
};
function deviceId() {
  let d = localStorage.getItem('fb_device');
  if (!d) { d = crypto.randomUUID(); localStorage.setItem('fb_device', d); }
  return d;
}

/* ---------- local storage "database" (mirrors the MySQL tables in /database/favorbank.sql) ---------- */
const uid = p => p + '-' + Math.random().toString(36).slice(2, 8);
const now = () => new Date().toISOString();
const r2 = n => Math.round(n * 100) / 100;
const load = () => JSON.parse(localStorage.getItem(DB_KEY) || 'null') || seed();
const save = db => localStorage.setItem(DB_KEY, JSON.stringify(db));

/* BR-FB-04: every movement = one balanced debit + credit entry */
function post(db, debit, credit, amount, ref, note) {
  if (!(amount > 0) || !debit || !credit || debit === credit) fail(103);
  db.ledger.push({ entry_id: db.ledger.length + 1, debit_acc: debit, credit_acc: credit, amount: r2(amount), txn_ref: ref, note, created_at: now() });
}
/* BR-FB-10: balances are always calculated from ledger history, never stored */
const balance = (db, acc) => r2(db.ledger.reduce((s, e) => s + (e.credit_acc === acc ? e.amount : 0) - (e.debit_acc === acc ? e.amount : 0), 0));
const escrowOf = (db, id) => r2(db.txns.filter(t => t.consumer_id === id && ['ESCROW_LOCKED', 'DISPUTED'].includes(t.status)).reduce((s, t) => s + t.amount, 0));

function audit(db, type, detail, userId) {
  db.audit.push({ event_type: type, detail, user_id: userId || null, created_at: now() });
}
function me(db) {
  const u = db.users.find(x => x.user_id === db.session);
  if (!u) { audit(db, 'UNAUTHORIZED', 'No session'); fail(102); }
  return u;
}
const nameOf = (db, id) => (db.users.find(u => u.user_id === id) || {}).name || 'Unknown';

function seed() {
  const db = { users: [], listings: [], txns: [], ledger: [], audit: [], session: null };
  const add = (name, email, role) => {
    const u = { user_id: uid('usr'), name, email, password: 'demo123', role, skills: [], created_at: now() };
    db.users.push(u); post(db, 'SYSTEM_BONUS', u.user_id, 3, 'SIGNUP', 'Sign-up bonus'); return u;   // BR-FB-01
  };
  const maya = add('Maya Santos', 'maya@demo.com', 'user'); maya.skills = ['Guitar', 'Spanish'];
  const ben = add('Ben Reyes', 'ben@demo.com', 'user'); ben.skills = ['Plumbing', 'Bike repair'];
  const adm = add('FavorBank Admin', 'admin@favorbank.ph', 'admin'); adm.password = 'admin123';
  const L = (o, title, description, category, hours) => db.listings.push({ listing_id: uid('lst'), owner_id: o.user_id, title, description, category, hours, price: hours, created_at: now() });
  L(maya, 'Beginner guitar lessons', 'Chords, strumming and your first full song. Bring any guitar.', 'Tutoring', 1);
  L(maya, 'Spanish conversation practice', 'Relaxed speaking practice for A2 to B1 learners.', 'Tutoring', 1);
  L(ben, 'Fix a leaking faucet', 'Diagnose and repair kitchen or bathroom faucet leaks.', 'Home', 2);
  L(ben, 'Bike tune-up', 'Brakes, gears and chain adjusted so it rides smooth.', 'Other', 1.5);
  save(db); return db;
}

/* ---------- actions (each one maps to a future PHP endpoint of the same name) ---------- */
const Local = {
  register(db, { name, email, password }) {                       // FR-1 POST /api/v1/auth/register
    if (!name || !email || !password || password.length < 6) fail('ERR-FB-VAL', 'Enter your name, a valid email and a password of 6+ characters.');
    if (db.users.some(u => u.email.toLowerCase() === email.toLowerCase())) fail('ERR-FB-VAL', 'An account with this email already exists.');
    const u = { user_id: uid('usr'), name, email, password, role: 'user', skills: [], created_at: now() };
    db.users.push(u);
    if (!db.ledger.some(e => e.credit_acc === u.user_id && e.txn_ref === 'SIGNUP')) post(db, 'SYSTEM_BONUS', u.user_id, 3, 'SIGNUP', 'Sign-up bonus'); // exactly once
    db.session = u.user_id; return { user_id: u.user_id };
  },
  login(db, { email, password }) {
    const u = db.users.find(x => x.email.toLowerCase() === (email || '').toLowerCase() && x.password === password);
    if (!u) fail('ERR-FB-VAL', 'Email or password is incorrect.');
    db.session = u.user_id; return { user_id: u.user_id };
  },
  logout(db) { db.session = null; },
  session(db) { const u = db.users.find(x => x.user_id === db.session); return u ? { user_id: u.user_id, name: u.name, role: u.role } : null; },

  profile(db) {                                                    // FRD Step 2
    const u = me(db);
    const done = db.txns.filter(t => t.status === 'COMPLETED' && (t.consumer_id === u.user_id || t.provider_id === u.user_id)).map(t => view(db, t, u.user_id));
    const gave = done.filter(t => t.my_role === 'Provider').length;
    const badges = ['Early member'];
    if (done.length >= 1) badges.push('First favor');
    if (gave >= 1) badges.push('Helping hand');
    if (done.length >= 3) badges.push('Trusted neighbor');
    return { user_id: u.user_id, name: u.name, email: u.email, role: u.role, skills: u.skills, badges, rating_score: null,
      balance: balance(db, u.user_id), escrow: escrowOf(db, u.user_id), history: done };
  },
  addSkill(db, { skill }) {
    const u = me(db); skill = (skill || '').trim();
    if (skill && !u.skills.includes(skill)) u.skills.push(skill);
  },

  listings(db) {                                                   // FR-2 GET listings
    me(db);
    return db.listings.map(l => ({ ...l, owner_name: nameOf(db, l.owner_id) })).reverse();
  },
  createListing(db, { title, description, category, hours }) {     // FR-2 POST /api/v1/listings
    const u = me(db); hours = Number(hours);
    if (!title || !description || !(hours > 0)) fail('ERR-FB-VAL', 'Add a title, description and hours of labor.');
    db.listings.push({ listing_id: uid('lst'), owner_id: u.user_id, title, description, category, hours, price: r2(hours * 1), created_at: now() }); // BR-FB-03
  },

  book(db, { listing_id }) {                                       // FR-3 POST /api/v1/transactions/book
    const u = me(db);
    const l = db.listings.find(x => x.listing_id === listing_id);
    if (!l) fail('ERR-FB-VAL', 'This offer is no longer available.');
    if (l.owner_id === u.user_id) fail('ERR-FB-VAL', 'You cannot book your own offer.');
    const amount = r2(l.hours * 1);                                // server decides the price, never the client
    if (balance(db, u.user_id) < amount) { audit(db, 'INSUFFICIENT_FT', l.listing_id, u.user_id); fail(101); } // BR-FB-05
    const d = new Date(), ref = 'TXN-FB-' + d.toISOString().slice(0, 10).replace(/-/g, '') + '-' + String(1100 + db.txns.length + 1);
    const t = { txn_id: uid('txn'), txn_ref: ref, listing_id: l.listing_id, consumer_id: u.user_id, provider_id: l.owner_id, amount, hours: l.hours,
      status: 'ESCROW_LOCKED', consumer_confirmed: false, provider_confirmed: false, created_at: now() };
    post(db, u.user_id, 'ESCROW:' + t.txn_id, amount, ref, 'Escrow locked');   // BR-FB-06
    db.txns.push(t);
    return { status: 'ESCROW_LOCKED', transaction_ref: ref, escrow_amount: amount, consumer_remaining_balance: balance(db, u.user_id) };
  },
  transactions(db) {
    const u = me(db);
    return db.txns.filter(t => t.consumer_id === u.user_id || t.provider_id === u.user_id).map(t => view(db, t, u.user_id)).reverse();
  },
  confirm(db, { txn_id }) {                                        // BR-FB-08 (dual confirmation)
    const u = me(db), t = db.txns.find(x => x.txn_id === txn_id);
    if (!t || ![t.consumer_id, t.provider_id].includes(u.user_id)) { audit(db, 'UNAUTHORIZED', 'confirm ' + txn_id, u.user_id); fail(102); }
    if (t.status === 'DISPUTED') fail(105);
    if (t.status !== 'ESCROW_LOCKED') fail('ERR-FB-VAL', 'This transaction is already closed.');
    if (u.user_id === t.consumer_id) t.consumer_confirmed = true; else t.provider_confirmed = true;
    if (t.consumer_confirmed && t.provider_confirmed) {
      post(db, 'ESCROW:' + t.txn_id, t.provider_id, t.amount, t.txn_ref, 'Escrow released'); t.status = 'COMPLETED';
      return { released: true, message: 'Both confirmed. ' + t.amount.toFixed(2) + ' FT released to the provider.' };
    }
    return { released: false, message: ERR[104].replace('Both parties must confirm', 'Waiting for the other party. Both must confirm') };
  },
  dispute(db, { txn_id }) {                                        // FR-4 PUT /api/v1/transactions/dispute
    const u = me(db), t = db.txns.find(x => x.txn_id === txn_id);
    if (!t || ![t.consumer_id, t.provider_id].includes(u.user_id)) { audit(db, 'UNAUTHORIZED', 'dispute ' + txn_id, u.user_id); fail(102); }
    if (t.status !== 'ESCROW_LOCKED') fail('ERR-FB-VAL', 'Only active transactions can be disputed.');
    t.status = 'DISPUTED'; audit(db, 'DISPUTE', t.txn_ref, u.user_id);
    return { message: ERR[105] };                                  // BR-FB-09 escrow frozen
  },
  disputes(db) {
    const u = me(db);
    if (u.role !== 'admin') { audit(db, 'UNAUTHORIZED', 'disputes list', u.user_id); fail(102); }
    return db.txns.filter(t => t.status === 'DISPUTED').map(t => view(db, t, u.user_id));
  },
  resolve(db, { txn_id, decision }) {                              // FRD Step 8
    const u = me(db);
    if (u.role !== 'admin') { audit(db, 'UNAUTHORIZED', 'resolve ' + txn_id, u.user_id); fail(102); }
    const t = db.txns.find(x => x.txn_id === txn_id);
    if (!t || t.status !== 'DISPUTED') fail('ERR-FB-VAL', 'This dispute is no longer open.');
    if (decision === 'release') { post(db, 'ESCROW:' + t.txn_id, t.provider_id, t.amount, t.txn_ref, 'Admin released escrow'); t.status = 'COMPLETED'; }
    else { post(db, 'ESCROW:' + t.txn_id, t.consumer_id, t.amount, t.txn_ref, 'Admin refunded escrow'); t.status = 'REFUNDED'; }
    audit(db, 'RESOLVED_' + decision.toUpperCase(), t.txn_ref, u.user_id);
  },
  ledger(db) {
    const u = me(db), all = u.role === 'admin';
    const label = a => a.startsWith('ESCROW:') ? 'Escrow' : a === 'SYSTEM_BONUS' ? 'FavorBank bonus' : nameOf(db, a);
    return db.ledger.filter(e => all || [e.debit_acc, e.credit_acc].includes(u.user_id) || (e.debit_acc.startsWith('ESCROW:') && db.txns.some(t => 'ESCROW:' + t.txn_id === e.debit_acc && (t.consumer_id === u.user_id || t.provider_id === u.user_id))))
      .map(e => ({ ...e, debit: label(e.debit_acc), credit: label(e.credit_acc) })).reverse();
  },
  resetDemo() { localStorage.removeItem(DB_KEY); }
};
function view(db, t, userId) {
  const l = db.listings.find(x => x.listing_id === t.listing_id) || {};
  return { ...t, title: l.title || 'Removed offer', consumer_name: nameOf(db, t.consumer_id), provider_name: nameOf(db, t.provider_id),
    my_role: t.consumer_id === userId ? 'Consumer' : t.provider_id === userId ? 'Provider' : 'Admin' };
}
