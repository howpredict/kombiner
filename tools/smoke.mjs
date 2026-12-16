/**
 * Смоук-тест сайта через CDP: проверяет каталог, переключатель цен,
 * ссылки на контакты (Авито), отсутствие модалки и мобильное меню.
 * Браузер должен быть запущен
 * с --remote-debugging-port=9333.
 *
 *   node tools/smoke.mjs <url> <width>
 */

const [, , url, widthArg] = process.argv;
const PORT = 9333;
const width = Number(widthArg || 1440);

const TEST = `(async () => {
  const sleep = (ms) => new Promise(r => setTimeout(r, ms));
  const q = (s) => document.querySelector(s);
  const all = (s) => [...document.querySelectorAll(s)];
  const out = {};

  out.title = document.title;
  out.cards = all('.card').length;
  out.statProducts = q('#statProducts') ? q('#statProducts').textContent : null;
  out.imagesBroken = all('.card__img').filter(i => !i.complete || i.naturalWidth === 0).length;
  out.badges = all('.card__badge').map(b => b.textContent);

  const prices = () => all('.card .js-main').map(e => e.textContent);
  out.pricesRetail = prices();
  q('.switch__btn[data-mode=opt]').click();
  await sleep(80);
  out.pricesOpt = prices();
  out.switchActive = q('.switch__btn.is-active').dataset.mode;

  // модалки заказа больше нет — кнопки ведут к контактам
  out.dialogGone = !q('dialog');
  out.headerCta = q('.site-header .btn') ? q('.site-header .btn').getAttribute('href') : null;
  out.cardCta = q('.card__cta') ? q('.card__cta').getAttribute('href') : null;
  out.avitoHref = q('#contactAvito') ? q('#contactAvito').getAttribute('href') : null;
  out.avitoName = q('#contactAvitoName') ? q('#contactAvitoName').textContent : null;
  out.hasMax = !!q('#contactMax');
  out.phoneHref = q('#contactPhone') ? q('#contactPhone').getAttribute('href') : null;
  out.phoneText = q('#contactPhone .contact__value') ? q('#contactPhone .contact__value').textContent : null;
  out.requestsVisible = q('#contactRequests') ? !q('#contactRequests').hidden : null;
  out.tgHidden = q('#contactTg') ? q('#contactTg').hidden : null;
  out.avitoHidden = q('#contactAvito') ? q('#contactAvito').hidden : null;
  out.btnCall = q('#btnCall') ? q('#btnCall').getAttribute('href') : null;
  out.sameAs = (() => {
    try { return JSON.parse(q('script[type="application/ld+json"]').textContent).sameAs || []; }
    catch (e) { return 'ERR'; }
  })();

  // мобильное меню
  const burger = q('#burger');
  out.burgerVisible = getComputedStyle(burger).display !== 'none';
  if (out.burgerVisible) {
    burger.click();
    await sleep(120);
    out.navOpen = q('#nav').classList.contains('is-open');
    burger.click();
  }

  out.demoBarVisible = !q('#demoBar').hidden;
  out.offerJson = (() => {
    try { return JSON.parse(q('script[type="application/ld+json"]').textContent).makesOffer.length; }
    catch (e) { return 'ERR'; }
  })();
  return JSON.stringify(out);
})()`;

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function main() {
  const res = await fetch(
    `http://127.0.0.1:${PORT}/json/new?${encodeURIComponent('about:blank')}`,
    { method: 'PUT' }
  );
  const target = await res.json();
  const ws = new WebSocket(target.webSocketDebuggerUrl);
  let id = 0;
  const pending = new Map();

  ws.addEventListener('message', (ev) => {
    const msg = JSON.parse(ev.data);
    if (msg.id && pending.has(msg.id)) {
      const { resolve, reject } = pending.get(msg.id);
      pending.delete(msg.id);
      msg.error ? reject(new Error(JSON.stringify(msg.error))) : resolve(msg.result);
    }
  });
  const send = (method, params = {}) =>
    new Promise((resolve, reject) => {
      const mid = ++id;
      pending.set(mid, { resolve, reject });
      ws.send(JSON.stringify({ id: mid, method, params }));
    });

  await new Promise((r) => ws.addEventListener('open', r, { once: true }));
  await send('Page.enable');
  await send('Runtime.enable');
  await send('Emulation.setDeviceMetricsOverride', {
    width, height: 900, deviceScaleFactor: 1, mobile: width < 700,
  });
  await send('Page.navigate', { url });

  for (let i = 0; i < 50; i++) {
    await sleep(150);
    const r = await send('Runtime.evaluate', { expression: 'document.readyState', returnByValue: true });
    if (r.result && r.result.value === 'complete') break;
  }
  await sleep(700);

  const out = await send('Runtime.evaluate', {
    expression: TEST, awaitPromise: true, returnByValue: true,
  });

  if (out.exceptionDetails) {
    console.log('FAIL', JSON.stringify(out.exceptionDetails.exception || out.exceptionDetails));
  } else {
    console.log(JSON.stringify(JSON.parse(out.result.value), null, 2));
  }

  await fetch(`http://127.0.0.1:${PORT}/json/close/${target.id}`);
  ws.close();
}

main().catch((e) => { console.error('FAIL', e.message); process.exit(1); });
