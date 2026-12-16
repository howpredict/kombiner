/**
 * Проверка страницы управления сайтом (admin.html) через CDP.
 * Запуск: node tools/admin-check.mjs <url>
 */

const [, , url] = process.argv;
const PORT = 9333;
const TEST = `(async () => {
  const out = {};
  out.title = document.title;
  out.productCards = document.querySelectorAll('#products .card').length;
  out.firstTitle = document.querySelector('#products .prod__title').textContent;

  const priceInputs = [...document.querySelectorAll('#products input[type=number]')];
  out.priceValues = priceInputs.map(i => i.value);

  priceInputs[0].value = '999';
  priceInputs[0].dispatchEvent(new Event('input', { bubbles: true }));
  const phone = document.getElementById('c_phone');
  phone.value = '+7 (999) 111-22-33';
  phone.dispatchEvent(new Event('input', { bubbles: true }));

  document.getElementById('btnPreview').click();
  const text = document.getElementById('resultText').value;
  out.has999 = text.includes('"retail": 999');
  out.hasPhone = text.includes('+7 (999) 111-22-33');
  out.startsWithComment = text.trimStart().startsWith('/*');
  out.textLength = text.length;
  out.demoChecked = document.getElementById('demoMode').checked;

  const before = out.productCards;
  document.getElementById('btnAdd').click();
  out.afterAdd = document.querySelectorAll('#products .card').length;
  out.addWorks = out.afterAdd === before + 1;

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
  await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 900, deviceScaleFactor: 1, mobile: false });
  await send('Page.navigate', { url });

  for (let i = 0; i < 50; i++) {
    await sleep(150);
    const r = await send('Runtime.evaluate', { expression: 'document.readyState', returnByValue: true });
    if (r.result && r.result.value === 'complete') break;
  }
  await sleep(500);

  const out = await send('Runtime.evaluate', { expression: TEST, awaitPromise: true, returnByValue: true });
  if (out.exceptionDetails) console.log('FAIL', JSON.stringify(out.exceptionDetails.exception || out.exceptionDetails));
  else console.log(JSON.stringify(JSON.parse(out.result.value), null, 2));

  await fetch(`http://127.0.0.1:${PORT}/json/close/${target.id}`);
  ws.close();
}

main().catch((e) => { console.error('FAIL', e.message); process.exit(1); });
