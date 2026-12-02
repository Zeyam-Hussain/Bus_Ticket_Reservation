// AllRide black-box tests: TC-01..TC-06 and TC-16 (Selenium), TC-07..TC-13 (API).
// Run:  node blackbox-all-tests.js          (API_ONLY=1 skips the Selenium cases)
const BASE = process.env.BASE_URL || 'http://localhost:8080';
const env = (name) => process.env[name] || '';
const TESTER = env('TESTER_EMAIL');
const U1 = { email: env('USER1_EMAIL'), password: env('USER1_PASSWORD') };
const U2 = { email: env('USER2_EMAIL'), password: env('USER2_PASSWORD') };
const API_ONLY = env('API_ONLY') === '1';

const results = [];
function record(id, status, note) {
  results.push({ id, status, note });
  console.log(`${id}  ${status.padEnd(7)} ${note}`);
}
async function run(id, fn) {
  try {
    const [ok, note] = await fn();
    record(id, ok ? 'PASS' : 'FAIL', note);
  } catch (e) {
    record(id, 'ERROR', e.message.split('\n')[0]);
  }
}

async function api(path, { token, body } = {}) {
  const res = await fetch(BASE + path, {
    method: body ? 'POST' : 'GET',
    headers: {
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: body ? JSON.stringify(body) : undefined,
  });
  const text = await res.text();
  let json;
  try { json = JSON.parse(text); } catch { json = { message: text.slice(0, 200) }; }
  return { code: res.status, ...json };
}

async function login(user) {
  const r = await api('/api/user/login.php', { body: user });
  if (!r.access_token) throw new Error(`Login failed for ${user.email}: ${r.code} ${r.message}`);
  return r.access_token;
}

// Seats N (odd) and N+1 are neighbours, the same rule book.php uses.
async function findRoute() {
  const search = await api('/api/route/search.php?source=&destination=');
  const routes = search.data || [];
  if (!routes.length) throw new Error('No active future route found. Add a route from the admin panel.');
  const wanted = env('ROUTE_ID');
  let best = 'none';
  for (const r of routes) {
    if (wanted && String(r.route_id) !== wanted) continue;
    const seats = (await api(`/api/route/seats.php?route_id=${r.route_id}`)).data || [];
    const free = new Set(seats.filter((s) => s.current_status === 'available').map((s) => Number(s.seat_id)));
    const pairs = [...free].filter((n) => n % 2 === 1 && free.has(n + 1)).sort((a, b) => a - b).map((n) => [n, n + 1]);
    console.log(`Route ${r.route_id}: ${seats.length} seats, ${free.size} free, ${pairs.length} free adjacent pairs`);
    // Four pairs for TC-07..TC-10 and a fifth for the single seat in TC-11.
    if (pairs.length >= 5) return { id: Number(r.route_id), pairs };
    best = `route ${r.route_id} has only ${pairs.length}`;
  }
  throw new Error(`Need a route with 5 free adjacent seat pairs (${best}). Add a bus with 40 seats and a new future route.`);
}

async function apiTests() {
  console.log('\n--- API cases (TC-07 to TC-13) ---');
  let t1, t2, route;
  try {
    t1 = await login(U1);
    t2 = await login(U2);
    route = await findRoute();
  } catch (e) {
    for (const n of ['07', '08', '09', '10', '11', '12', '13']) record(`TC-${n}`, 'ERROR', e.message);
    return;
  }
  const [p7, p8, p9, p10, p11] = route.pairs;
  const book = (token, seat, gender) =>
    api('/api/booking/book.php', { token, body: { route_id: route.id, seats: [{ seat_id: seat, gender }] } });
  const pay = (token, id) =>
    api('/api/payment/process.php', { token, body: { booking_id: id, payment_method: 'cash' } });
  const confirmed = async (token, seat, gender) => {
    const b = await book(token, seat, gender);
    if (b.code !== 201) throw new Error(`Booking seat ${seat} failed: ${b.code} ${b.message}`);
    const p = await pay(token, b.booking_ids[0]);
    if (p.code !== 201) throw new Error(`Payment failed: ${p.code} ${p.message}`);
    return b.booking_ids[0];
  };
  const say = (r) => `${r.code} ${r.message}`;

  await run('TC-07', async () => {
    const r = await book(t2, p7[0], 'Female');
    return [r.code === 201, `seat ${p7[0]} Female: ${say(r)}`];
  });
  await run('TC-08', async () => {
    await confirmed(t1, p8[0], 'Male');
    const r = await book(t1, p8[1], 'Female');
    return [r.code === 201, `same user, seat ${p8[1]} Female: ${say(r)} (API only; check UI manually, DEF-02)`];
  });
  await run('TC-09', async () => {
    await confirmed(t1, p9[0], 'Male');
    const r = await book(t2, p9[1], 'Male');
    return [r.code === 201, `other user, seat ${p9[1]} Male: ${say(r)}`];
  });
  await run('TC-10', async () => {
    await confirmed(t1, p10[0], 'Male');
    const r = await book(t2, p10[1], 'Female');
    return [r.code === 403, `other user, seat ${p10[1]} Female should be blocked: ${say(r)}`];
  });

  let bookingId;
  const status = async () => {
    const r = await api('/api/user/my_bookings.php', { token: t1 });
    const row = (r.data || []).find((b) => Number(b.booking_id) === Number(bookingId));
    return row ? row.booking_status : 'not found';
  };
  await run('TC-11', async () => {
    bookingId = await confirmed(t1, p11[0], 'Male');
    const s = await status();
    return [s === 'confirmed', `booking ${bookingId} status: ${s}`];
  });
  await run('TC-13', async () => {
    if (!bookingId) throw new Error('Skipped: TC-11 did not create a booking');
    const r = await book(t2, p11[0], 'Male');
    return [r.code === 409, `booked seat ${p11[0]} again: ${say(r)}`];
  });
  await run('TC-12', async () => {
    if (!bookingId) throw new Error('Skipped: TC-11 did not create a booking');
    const r = await api('/api/user/cancel_booking.php', { token: t1, body: { booking_id: bookingId } });
    const s = await status();
    return [r.code === 200 && s === 'cancelled', `cancel: ${say(r)}; status: ${s}`];
  });
}

async function withBrowser(fn) {
  // import() works whether the folder's package.json uses CommonJS or ES modules.
  const selenium = await import('selenium-webdriver');
  const { Builder, By, until } = selenium.default || selenium;
  const driver = await new Builder().forBrowser('chrome').build();
  // The red error box on both the register and login pages.
  const ERROR_BOX = By.css('div.bg-red-50 span.font-medium');
  const type = async (id, value) => {
    const el = await driver.wait(until.elementLocated(By.id(id)), 10000);
    await el.clear();
    await el.sendKeys(value);
  };
  const errorText = async () => {
    const els = await driver.findElements(ERROR_BOX);
    return els.length ? els[0].getText() : '';
  };
  // Waits for either the OTP page or an error message.
  const register = async (email, password) => {
    await driver.get(`${BASE}/register`);
    await type('full_name', 'Black Box Tester');
    await type('email', email);
    await type('phone', '03001234567');
    await type('password', password);
    await type('confirm_password', password);
    await driver.findElement(By.css('button[type="submit"]')).click();
    await driver.wait(async () => (await driver.getCurrentUrl()).includes('/verify-otp') || (await errorText()), 40000,
      'No OTP page and no error message after 40 seconds');
    const otp = (await driver.getCurrentUrl()).includes('/verify-otp');
    return { otp, message: otp ? 'OTP page opened' : await errorText() };
  };
  const tryLogin = async (email, password) => {
    await driver.get(`${BASE}/login`);
    await type('email', email);
    await type('password', password);
    await driver.findElement(By.id('login-submit-btn')).click();
    await driver.wait(async () => !(await driver.getCurrentUrl()).includes('/login') || (await errorText()), 20000,
      'Login gave no response after 20 seconds');
    return errorText();
  };
  try {
    await fn({ register, tryLogin });
  } finally {
    await driver.quit();
  }
}

const alias = (tag) => TESTER.replace('@', `+${tag}${Date.now()}@`);

async function registrationTests({ register }) {
  console.log('\n--- Registration cases (TC-01 to TC-06) ---');
  const expectOtp = (id, tag, password) => run(id, async () => {
    const r = await register(alias(tag), password);
    return [r.otp, r.message];
  });
  const expectError = (id, email, password, pattern) => run(id, async () => {
    const r = await register(email, password);
    return [!r.otp && pattern.test(r.message), r.message];
  });
  await expectOtp('TC-01', 'ep', 'Test@1234');
  await expectError('TC-02', 'Test.gmail.com', 'Test@1234', /valid email/i);
  await expectError('TC-03', U1.email, 'Test@1234', /already registered/i);
  await expectError('TC-04', alias('b7'), 'Test@12', /at least 8/i);
  await expectOtp('TC-05', 'b8', 'Test@123');
  await expectOtp('TC-06', 'b9', 'Test@1234');
}

async function lockoutTest({ tryLogin }) {
  console.log('\n--- Lockout case (TC-16) ---');
  await run('TC-16', async () => {
    for (let i = 1; i <= 5; i++) {
      const m = await tryLogin(U1.email, `Wrong@${i}999`);
      console.log(`  wrong attempt ${i}: ${m}`);
    }
    const m = await tryLogin(U1.email, U1.password);
    return [/too many failed attempts/i.test(m), m || 'login was allowed'];
  });
}

(async () => {
  const missing = ['TESTER_EMAIL', 'USER1_EMAIL', 'USER1_PASSWORD', 'USER2_EMAIL', 'USER2_PASSWORD'].filter((n) => !env(n));
  if (missing.length) {
    console.error(`Set these first: ${missing.join(', ')}`);
    process.exit(1);
  }
  const browser = async (id, fn) => {
    try { await withBrowser(fn); } catch (e) { record(id, 'ERROR', e.message.split('\n')[0]); }
  };
  if (!API_ONLY) await browser('TC-01..06', registrationTests);
  await apiTests();
  record('TC-14', 'MANUAL', 'full booking scenario and ticket check');
  record('TC-15', 'MANUAL', 'expired card on payment screen');
  // Runs last because it locks login for 15 minutes.
  if (!API_ONLY) await browser('TC-16', lockoutTest);

  console.log('\n=== SUMMARY ===');
  console.table(results.sort((a, b) => a.id.localeCompare(b.id)).map(({ id, status }) => ({ id, status })));
  if (results.some((r) => r.id === 'TC-16' && r.status === 'PASS')) console.log('TC-16 locked login. Reset: DELETE FROM login_attempts;');
})();
