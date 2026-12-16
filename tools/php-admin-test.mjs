/**
 * Сквозной тест PHP-админки: первый запуск → вход → правка → сохранение →
 * загрузка фото → добавление карточки → выход/вход.
 *
 *   node tools/php-admin-test.mjs <url-admin.php>
 */

const [, , url] = process.argv;
const PORT = 9333;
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

  async function evalJs(expression) {
    const r = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (r.exceptionDetails) {
      throw new Error('JS: ' + JSON.stringify(r.exceptionDetails.exception || r.exceptionDetails));
    }
    return r.result && r.result.value;
  }
  async function waitFor(expr, timeout = 15000) {
    const start = Date.now();
    while (Date.now() - start < timeout) {
      if (await evalJs(expr)) return true;
      await sleep(250);
    }
    return false;
  }

  await new Promise((r) => ws.addEventListener('open', r, { once: true }));
  await send('Page.enable');
  await send('Runtime.enable');
  await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 900, deviceScaleFactor: 1, mobile: false });
  await send('Page.navigate', { url });
  await waitFor("document.readyState === 'complete'");
  await sleep(400);

  const out = {};
  out.firstScreen = await evalJs("document.getElementById('btnSetup') ? 'setup' : (document.getElementById('btnLogin') ? 'login' : 'editor')");

  // 1. первый запуск: задаём пароль
  await evalJs(`(() => {
    document.getElementById('pw1').value = 'admin12345';
    document.getElementById('pw2').value = 'admin12345';
    document.getElementById('btnSetup').click();
  })()`);
  await sleep(1200);
  out.afterSetup = await waitFor("!!document.getElementById('btnSave')");
  out.editorOpened = await evalJs("!!document.getElementById('btnSave')");
  out.cards = await evalJs("document.querySelectorAll('#products .card').length");
  out.idReadonly = await evalJs("!!document.querySelector('#products input[readonly]')");
  out.unitSelects = await evalJs("document.querySelectorAll('#products select').length");
  out.avitoField = await evalJs("!!document.getElementById('c_avito')");

  // 2. правим цену и телефон
  out.before = await evalJs("document.querySelectorAll('#products input[type=number]')[0].value");
  await evalJs(`(() => {
    const i = document.querySelectorAll('#products input[type=number]')[0];
    i.value = '999'; i.dispatchEvent(new Event('input', { bubbles: true }));
    const ph = document.getElementById('c_phone');
    ph.value = '+7 (999) 123-45-67'; ph.dispatchEvent(new Event('input', { bubbles: true }));
  })()`);
  await evalJs("document.getElementById('btnSave').click()");
  await waitFor("/Сохранено|Ошибка/.test(document.getElementById('status').textContent)", 15000);
  out.saveStatus = await evalJs("document.getElementById('status').textContent");

  // 3. загрузка фото через интерфейс: подсовываем файл в input и жмём «Сохранить»
  out.upload = await evalJs(`(async () => {
    const c = document.createElement('canvas'); c.width = 1200; c.height = 900;
    const x = c.getContext('2d');
    const g = x.createLinearGradient(0, 0, 1200, 900);
    g.addColorStop(0, '#5a2a1c'); g.addColorStop(1, '#1a1210');
    x.fillStyle = g; x.fillRect(0, 0, 1200, 900);
    x.fillStyle = '#c6a06a'; x.font = '120px Georgia'; x.fillText('ТЕСТ', 520, 480);
    const blob = await new Promise(res => c.toBlob(res, 'image/jpeg', 0.85));
    const file = new File([blob], 'photo.jpg', { type: 'image/jpeg' });
    const input = document.querySelector('#products .card input[type=file]');
    const dt = new DataTransfer();
    dt.items.add(file);
    input.files = dt.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
    await new Promise(r => setTimeout(r, 1200));
    document.getElementById('btnSave').click();
    return { fileSet: true };
  })()`);
  await waitFor("/Сохранено|Ошибка/.test(document.getElementById('status').textContent)", 15000);
  out.statusAfterPhoto = await evalJs("document.getElementById('status').textContent");
  out.thumbVersioned = await evalJs(
    "!!(document.querySelector('#products .card .thumb') || {}).src && document.querySelector('#products .card .thumb').src.indexOf('?v=') > -1"
  );

  // 4. добавляем карточку и сохраняем
  await evalJs("document.getElementById('btnAdd').click()");
  out.cardsAfterAdd = await evalJs("document.querySelectorAll('#products .card').length");
  await evalJs("document.getElementById('btnSave').click()");
  await waitFor("/Сохранено|Ошибка/.test(document.getElementById('status').textContent)", 15000);
  out.saveStatus2 = await evalJs("document.getElementById('status').textContent");

  // 5. выход и вход
  await evalJs("document.getElementById('btnLogout').click()");
  await sleep(1200);
  out.loginPage = await waitFor("document.getElementById('pw')");
  await evalJs(`(() => {
    document.getElementById('pw').value = 'admin12345';
    document.getElementById('btnLogin').click();
  })()`);
  await sleep(1200);
  out.loggedInAgain = await waitFor("document.getElementById('btnSave')", 10000);

  // 6. неверный пароль не пускает
  await evalJs("document.getElementById('btnLogout').click()");
  await sleep(1000);
  out.badLogin = await evalJs(`(async () => {
    const r = await fetch('admin.php?action=login', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ password: 'wrongpassword' })
    });
    const j = await r.json();
    return { status: r.status, ok: j.ok };
  })()`);

  console.log(JSON.stringify(out, null, 2));
  await fetch(`http://127.0.0.1:${PORT}/json/close/${target.id}`);
  ws.close();
}

main().catch((e) => { console.error('FAIL', e.message); process.exit(1); });
