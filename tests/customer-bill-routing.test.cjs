const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('public/assets/js/app.js', 'utf8');
const billHash = 'ijokbmjkngkfcofekbhedodgdbljdodnhhlbmkialjmakceflhdlocodnjffekha';

function setup({ path = '/' + billHash, hash = '', doc = '68005652', verifiedHash = billHash, closed = false, staff = null, base = 'https://example.test/' } = {}) {
  const listeners = {};
  const attrs = { 'data-initial-route': closed ? 'closed' : 'menu' };
  const location = { pathname: path, search: '', hash, href: 'https://example.test' + path + hash };
  location.replace = url => { location.href = url; };
  const history = { state: null, replaceState(_state, _title, url) { const parsed = new URL(url, 'https://example.test'); Object.assign(location, { pathname: parsed.pathname, search: parsed.search, hash: parsed.hash, href: parsed.href }); }, pushState(_state, _title, url) { this.replaceState(null, '', url); } };
  const document = { baseURI: base, documentElement: { getAttribute: k => attrs[k], setAttribute: (k, v) => { attrs[k] = v; }, removeAttribute: k => { delete attrs[k]; } }, addEventListener(name, fn) { if (name === 'alpine:init') listeners.alpine = fn; }, querySelector() { return null; }, hidden: false };
  const storage = { getItem() { return null; }, setItem() {}, removeItem() {} };
  const window = { location, appBillHash: verifiedHash, appResolvedDoc: doc, appBranch: '001', __IMDEE_STAFF__: staff, matchMedia: () => ({ matches: false }), addEventListener(name, fn) { listeners[name] = fn; }, scrollY: 0, innerHeight: 800 };
  let factory;
  const context = { window, document, location, history, URL, URLSearchParams, localStorage: storage, sessionStorage: storage, performance: { getEntriesByType: () => [] }, Alpine: { data(_name, fn) { factory = fn; } }, setInterval() {}, setTimeout() {}, requestAnimationFrame() {}, console };
  context.fetch = async () => ({ ok: true, json: async () => ({ availableIds: ['dish'] }) });
  vm.runInNewContext(source, context);
  listeners.alpine();
  const app = factory('menu', closed, '10', doc, false);
  const syncBill = app.syncBill;
  app.$watch = () => {}; app.$nextTick = () => {}; app.syncBill = async () => {}; app.loadMenu = async () => {};
  return { app, location, listeners, attrs, context, syncBill };
}

test('verified customer QR with #login opens the bill and retains its document', async () => {
  const { app, location } = setup({ hash: '#login' });
  await app.init();
  assert.equal(app.page, 'menu'); assert.equal(app.docNo, '68005652'); assert.equal(location.hash, '#menu');
});

test('checkout sends once without a confirmation and shows success in history', async () => {
  const { app, context } = setup();
  app.canOrder = true;
  app.cartReady = true;
  app.cart = [{ id: 'dish', qty: 1 }];
  app.t = text => text;
  app.alert = () => assert.fail('Checkout should not show a popup');
  let complete;
  let requests = 0;
  context.placeOrder = () => {
    requests += 1;
    return new Promise(resolve => { complete = resolve; });
  };
  vm.runInNewContext('PosStore.placeOrder = placeOrder', context);

  const pending = app.submitOrder();
  await app.submitOrder();
  await new Promise(resolve => setImmediate(resolve));
  assert.equal(requests, 1);
  assert.equal(app.sending, true);
  complete({ docNo: '68005652' });
  await pending;

  assert.equal(app.sending, false);
  assert.equal(app.orderSubmitted, true);
  assert.equal(app.cart.length, 0);
  assert.equal(app.page, 'history');
});

test('checkout keeps the cart when the order is rejected and allows another attempt', async () => {
  const { app, context } = setup();
  app.canOrder = true;
  app.cartReady = true;
  app.cart = [{ id: 'dish', qty: 1 }];
  app.t = text => text;
  app.language = 'th';
  app.alert = () => assert.fail('Checkout should report errors inline');
  vm.runInNewContext("PosStore.placeOrder = async () => { throw Object.assign(new Error('Rejected'), { status: 422 }); }", context);

  await app.submitOrder();
  assert.equal(app.orderError, 'Rejected');
  assert.equal(app.cart.length, 1);
  assert.equal(app.sending, false);

  vm.runInNewContext("PosStore.placeOrder = async () => ({ docNo: '68005652' })", context);
  await app.submitOrder();
  assert.equal(app.orderSubmitted, true);
});

test('verified customer QR never navigates to login, including history changes', async () => {
  const { app, location, listeners } = setup();
  await app.init();
  app.navigate('login'); assert.equal(app.page, 'menu');
  location.hash = '#login'; listeners.hashchange(); assert.equal(app.page, 'menu');
});

test('closed verified bill routes login requests to the closed page', async () => {
  const { app, location } = setup({ hash: '#login', closed: true });
  await app.init(); app.navigate('login');
  assert.equal(app.page, 'closed'); assert.equal(app.docNo, '68005652'); assert.equal(location.hash, '#closed');
});

test('staff route and missing verification do not gain customer-bill routing', async () => {
  const noBill = setup({ path: '/', doc: '', verifiedHash: '', hash: '' });
  await noBill.app.init(); assert.equal(noBill.app.page, 'login');
  const staffPath = setup({ path: '/staff/tables/' + billHash, doc: '', verifiedHash: '', hash: '' });
  await staffPath.app.init(); assert.equal(staffPath.app.page, 'login');
});

test('closed staff bill redirects to the table list under the app base path', async () => {
  const { app, location } = setup({ path: '/service-ordering/staff/tables/' + billHash, base: 'https://example.test/service-ordering/', hash: '#closed', closed: true, staff: { emId: '1' } });
  await app.init();
  assert.equal(location.href, 'https://example.test/service-ordering/staff/tables/');
});

test('staff returns to tables when a bill closes during use', async () => {
  const { app, location, context, syncBill } = setup({ path: '/staff/tables/' + billHash, staff: { emId: '1' } });
  vm.runInNewContext("PosStore.readBill = async () => ({ bill: { docNo: '68005652', docSts: 1 } })", context);
  await syncBill.call(app);
  assert.equal(location.href, 'https://example.test/staff/tables/');
});

test('scrolling keeps mobile navigation open in the cart but still collapses it on the menu', async () => {
  const { app, listeners, context } = setup();
  const frames = [];
  context.window.requestAnimationFrame = callback => frames.push(callback);
  context.document.documentElement.scrollHeight = 2000;
  await app.init();
  app.page = 'cart';
  app.navHidden = true;
  context.window.scrollY = 200;
  listeners.scroll(); frames.shift()();
  assert.equal(app.navHidden, false);
  app.page = 'menu';
  context.window.scrollY = 300;
  listeners.scroll(); frames.shift()();
  assert.equal(app.navHidden, true);
});

test('sold-out changes propagate to open details and cart, including reopening sales', async () => {
  const { app, context } = setup();
  app.items = [{ id: 'A', available: true }];
  app.detailOpen = true;
  app.selected = { ...app.items[0] };
  app.cart = [{ id: 'A ', qty: 2 }];
  await app.refreshAvailability();
  assert.equal(app.selected.available, false);
  assert.equal(app.cart[0].available, false);
  assert.equal(app.items[0].available, false);
  context.fetch = async () => ({ ok: true, json: async () => ({ availableIds: ['A'] }) });
  await app.refreshAvailability();
  assert.equal(app.selected.available, true);
  assert.equal(app.cart[0].available, true);
});

for (const action of ['saveDetail', 'quickOrder', 'submitOrder']) {
  test(action + ' blocks a stale selection without writing an order or clearing the cart', async () => {
    const { app, context } = setup();
    Object.assign(app, { canOrder: true, cartReady: true, detailOpen: true, detailQty: 1, detailNote: '',
      selected: { id: 'A', name: 'Soup', available: true, price: 20 }, cart: [{ id: 'dish' }, { id: 'A', name: 'Soup' }] });
    app.t = text => text;
    const alerts = [];
    app.alert = async options => { alerts.push(options); return { isConfirmed: true }; };
    let writes = 0;
    context.write = () => { writes++; };
    vm.runInNewContext('PosStore.placeOrder = write', context);
    app.commitCart = context.write;
    await app[action]();
    assert.equal(writes, 0);
    assert.equal(app.sending, false);
    assert.equal(app.cart.length, 2);
    assert.equal(alerts.at(-1).text, 'Soup');
  });
}
