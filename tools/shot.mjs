/**
 * Служебный скрипт для скриншотов сайта через Chrome DevTools Protocol.
 * Браузер должен быть уже запущен с --remote-debugging-port=9333.
 *
 *   node tools/shot.mjs <url> <width> <out.png> [height]
 */

import fs from 'node:fs';

const [, , url, widthArg, outPath, heightArg, evalScript] = process.argv;
const PORT = 9333;
const width = Number(widthArg || 1440);
const height = Number(heightArg || 900);

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function newTarget(targetUrl) {
  const res = await fetch(`http://127.0.0.1:${PORT}/json/new?${encodeURIComponent(targetUrl)}`, {
    method: 'PUT',
  });
  return res.json();
}

async function main() {
  const target = await newTarget('about:blank');
  const ws = new WebSocket(target.webSocketDebuggerUrl);
  let id = 0;
  const pending = new Map();

  ws.addEventListener('message', (ev) => {
    const msg = JSON.parse(ev.data);
    if (msg.id && pending.has(msg.id)) {
      const { resolve, reject } = pending.get(msg.id);
      pending.delete(msg.id);
      if (msg.error) reject(new Error(JSON.stringify(msg.error)));
      else resolve(msg.result);
    }
  });

  const send = (method, params = {}) =>
    new Promise((resolve, reject) => {
      const msgId = ++id;
      pending.set(msgId, { resolve, reject });
      ws.send(JSON.stringify({ id: msgId, method, params }));
    });

  await new Promise((resolve, reject) => {
    ws.addEventListener('open', resolve, { once: true });
    ws.addEventListener('error', reject, { once: true });
  });

  await send('Page.enable');
  await send('Runtime.enable');
  await send('Emulation.setDeviceMetricsOverride', {
    width,
    height,
    deviceScaleFactor: 2,
    mobile: width < 700,
  });
  await send('Page.navigate', { url });

  // ждём полной загрузки
  for (let i = 0; i < 60; i++) {
    await sleep(200);
    try {
      const r = await send('Runtime.evaluate', {
        expression: 'document.readyState',
        returnByValue: true,
      });
      if (r.result && r.result.value === 'complete') break;
    } catch {
      /* страница ещё грузится */
    }
  }
  await sleep(900); // шрифты, анимации появления

  if (evalScript) {
    await send('Runtime.evaluate', { expression: evalScript, awaitPromise: true });
    await sleep(800);
  }

  // прокручиваем страницу, чтобы сработали IntersectionObserver-анимации
  await send('Runtime.evaluate', {
    expression: `(async () => {
      const step = window.innerHeight * 0.8;
      for (let y = 0; y < document.body.scrollHeight; y += step) {
        window.scrollTo(0, y);
        await new Promise(r => setTimeout(r, 60));
      }
      window.scrollTo(0, 0);
    })()`,
    awaitPromise: true,
  });
  await sleep(700);

  const metrics = await send('Page.getLayoutMetrics');
  const fullHeight = evalScript ? height : Math.ceil(metrics.cssContentSize.height);

  await send('Emulation.setDeviceMetricsOverride', {
    width,
    height: fullHeight,
    deviceScaleFactor: 2,
    mobile: width < 700,
  });
  await sleep(500);

  const shot = await send('Page.captureScreenshot', {
    format: 'png',
    captureBeyondViewport: !evalScript,
    ...(evalScript ? { clip: { x: 0, y: 0, width, height, scale: 1 } } : {}),
  });

  fs.writeFileSync(outPath, Buffer.from(shot.data, 'base64'));
  console.log(`saved ${outPath} (${width}x${fullHeight})`);

  await fetch(`http://127.0.0.1:${PORT}/json/close/${target.id}`);
  ws.close();
}

main().catch((err) => {
  console.error('FAIL', err.message);
  process.exit(1);
});
