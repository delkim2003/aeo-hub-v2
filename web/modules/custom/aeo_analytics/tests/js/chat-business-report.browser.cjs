/**
 * @file
 * N18: Browser-Probe fuer js/chat-business-report.js in echtem Chromium.
 *
 * Aufruf: PLAYWRIGHT=<Pfad zum Paket playwright-core> node <diese Datei>
 * Drupal, once und der Endpunkt sind nachgestellt.
 */

const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT || 'playwright-core');

const source = fs.readFileSync(path.join(__dirname, '../../js/chat-business-report.js'), 'utf8');

(async () => {
  const browser = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
  const page = await browser.newPage();
  let reply;
  let calls = 0;

  await page.route('**/*', (route) => {
    if (route.request().method() !== 'POST') {
      return route.fulfill({
        contentType: 'text/html',
        body: '<details><summary>Bericht</summary><div data-aeo-business-report data-endpoint="/api"></div></details>',
      });
    }
    calls++;
    return reply(route);
  });

  const json = (body) => (route) => route.fulfill({ contentType: 'application/json', body: JSON.stringify(body) });
  const text = () => page.locator('[data-aeo-business-report]').textContent();
  const settled = (needle) => page.waitForFunction((n) => document.querySelector('[data-aeo-business-report]').textContent.includes(n), needle, { timeout: 5000 });

  const start = async (shortTimeout) => {
    calls = 0;
    await page.goto('http://probe.test/');
    await page.evaluate((short) => {
      window.drupalSettings = {};
      window.once = (id, selector, context) => context.querySelectorAll(selector);
      window.Drupal = { behaviors: {}, t: (s) => s };
      if (short) {
        // Zeitlimit fuer die Probe verkuerzen, den Wert merken.
        const original = AbortSignal.timeout.bind(AbortSignal);
        AbortSignal.timeout = (ms) => {
          window.requestedTimeout = ms;
          return original(200);
        };
      }
    }, shortTimeout);
    await page.addScriptTag({ content: source });
    await page.evaluate(() => Drupal.behaviors.aeoChatBusinessReport.attach(document));
  };
  const toggle = async () => {
    await page.click('summary');
    await page.waitForTimeout(150);
  };
  const reopen = async () => {
    await toggle();
    await toggle();
  };

  // 1. Haengender Endpunkt: Zeitlimit greift, erneuter Versuch moeglich.
  reply = () => {};
  await start(true);
  await toggle();
  await settled('konnte nicht geladen werden');
  assert.strictEqual(await page.evaluate(() => window.requestedTimeout), 30000);
  console.log('ok 1 Timeout zeigt Fehlermeldung');

  // 2. Antwort ohne html: Meldung statt "undefined".
  reply = json({ is_stale: false });
  await start(false);
  await toggle();
  await settled('konnte nicht geladen werden');
  assert.ok(!(await text()).includes('undefined'));
  console.log('ok 2 fehlendes html');

  // 3. Veraltet bzw. ausstehend: beim Aufklappen neu laden, dann nicht mehr.
  for (const flag of ['is_stale', 'is_pending']) {
    reply = json({ html: '<p>alt</p>', [flag]: true });
    await start(false);
    await toggle();
    await settled('alt');
    reply = (route) => route.fulfill({ status: 500, body: '' });
    await reopen();
    assert.strictEqual(await text(), 'alt', 'Fehler beim Nachladen laesst den Bericht stehen.');
    reply = json({ html: '<p>neu</p>', is_stale: false, is_pending: false });
    await reopen();
    await settled('neu');
    await reopen();
    assert.strictEqual(calls, 3);
    console.log(`ok 3 ${flag}: nachgeladen, fertiger Bericht bleibt`);
  }

  await browser.close();
})().catch((error) => {
  console.error(error);
  process.exit(1);
});
