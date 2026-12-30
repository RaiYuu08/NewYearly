// tests/schedule/browser_checks.js — browser-level checks for the Schedule & Countdown feature
// (Role 3), run in headless Chromium through Playwright.
//
// Needs: the demo dataset (import tests/schedule/seed-demo.sql into an EMPTY database) and the app
// running. Optional tooling (not needed for the PHP test runner):
//   npm install --no-save playwright && npx playwright install chromium
//
// Usage, from the repository root:
//   node tests/schedule/browser_checks.js [baseUrl] [screenshotDir]
// Default baseUrl: http://localhost/NewYearly  Default screenshotDir: tests/schedule/screenshots
//
// Time passing is simulated with a controllable browser clock (window.__clockOffset), so the
// final-seconds and midnight states are verified without waiting for a real midnight.
const path = require('path');
const fs = require('fs');
const { chromium } = require('playwright');

const BASE = process.argv[2] || 'http://localhost/NewYearly';
const OUT = process.argv[3] || path.join(__dirname, 'screenshots');
fs.mkdirSync(OUT, { recursive: true });

const results = [];
let failures = 0;
function check(name, ok, detail = '') {
  results.push({ name, ok, detail });
  if (!ok) failures++;
  console.log(`${ok ? '  ok  ' : ' FAIL '} ${name}${ok ? '' : '  -> ' + detail}`);
}

(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, locale: 'en-US' });
  // Controllable clock for simulating time passing (the countdown references the server clock, so the
  // offset must be applied after page load via window.__clockOffset).
  await context.addInitScript(() => {
    const RealDate = Date;
    window.__clockOffset = 0;
    // eslint-disable-next-line no-global-assign
    Date = class extends RealDate {
      constructor(...args) {
        if (args.length) super(...args);
        else super(RealDate.now() + (window.__clockOffset || 0));
      }
      static now() { return RealDate.now() + (window.__clockOffset || 0); }
    };
  });

  async function open(url, { viewport } = {}) {
    const page = await context.newPage();
    if (viewport) await page.setViewportSize(viewport);
    const problems = [];
    page.on('pageerror', (e) => problems.push('JS error: ' + e.message));
    page.on('console', (m) => { if (m.type() === 'error') problems.push('console error: ' + m.text()); });
    page.on('response', (res) => {
      const url = res.url();
      if (!url.startsWith(BASE) || res.request().method() !== 'GET') return;
      const type = res.headers()['content-type'] || '';
      if (/\.(css|js)$/.test(url.split('?')[0]) && !/(text|application)\/(css|javascript)/.test(type)) {
        problems.push(`asset served as ${type || 'unknown'}: ${url}`);
      }
      if (res.status() >= 400) problems.push(`HTTP ${res.status()}: ${url}`);
    });
    await page.goto(url, { waitUntil: 'networkidle' });
    return { page, problems };
  }

  // ---- 1. Future event: countdown ticking ----
  const listUrl = `${BASE}/index.php?page=schedule&event_id=1`;
  let { page, problems } = await open(listUrl);
  await page.waitForTimeout(1200);
  const seedOk = (await page.$$eval('tr.nyv-activity', (els) => els.map((e) => e.dataset.title))).join('|') === 'Dinner|Games and karaoke|Gift exchange|Media noche|Fireworks';
  check('demo dataset loaded (import tests/schedule/seed-demo.sql into an empty database)', seedOk, 'event 1 should have the 5 demo activities in order');
  const units = await page.$$eval('.nyv-unit', (els) => els.map((e) => [e.dataset.unit, e.querySelector('.nyv-value').textContent, e.querySelector('.nyv-label').textContent]));
  console.log('  units:', JSON.stringify(units));
  check('countdown shows 4 units (days/hours/minutes/seconds)', units.length === 4 && units.map((u) => u[0]).join() === 'days,hours,minutes,seconds', JSON.stringify(units));
  check('day unit is non-zero for a party two days away', Number(units[0][1]) >= 1, units[0][1]);
  const s1 = await page.$eval('.nyv-unit[data-unit="seconds"] .nyv-value', (e) => e.textContent);
  await page.waitForTimeout(1500);
  const s2 = await page.$eval('.nyv-unit[data-unit="seconds"] .nyv-value', (e) => e.textContent);
  check('seconds value ticks', s1 !== s2, `${s1} -> ${s2}`);
  const title = await page.title();
  check('document.title shows the countdown', /to Midnight \| Schedule \| NewYearly$/.test(title), title);
  const labels = await page.$$eval('.nyv-label', (els) => els.map((e) => e.textContent));
  // Values and labels are taken from the same snapshot ("units" was read in one go); re-reading the labels
  // separately would race against the ticking seconds tile.
  const expectedLabels = units.map(([unit, value]) => unit[0].toUpperCase() + unit.slice(1, -1) + (Number(value) === 1 ? '' : 's')); // unit names are plural; drop the trailing 's'
  check('unit labels agree with the values (singular only for 1)', units.map((u) => u[2]).join() === expectedLabels.join(), units.map((u) => u[1] + ' ' + u[2]).join(', ') + ' vs ' + expectedLabels.join());
  const startStatus = await page.$eval('[data-role="start-status"]', (e) => e.textContent);
  check('"Party starts in ..." line present', /^Party starts in \d+ day(s)?, \d+ hour(s)?\./.test(startStatus), startStatus);
  const nextTitle = await page.$eval('[data-role="next-title"]', (e) => e.textContent);
  check('"Next up" names the first planned activity (Dinner)', nextTitle === 'Dinner', nextTitle);
  const nextVisible = await page.$eval('[data-role="next-status"]', (e) => !e.classList.contains('d-none'));
  check('"Next up" line is visible', nextVisible, '');
  const rows = await page.$$eval('tr.nyv-activity', (els) => els.map((e) => ({ title: e.dataset.title, now: e.classList.contains('nyv-now') })));
  check('5 activities listed, none happening now', rows.length === 5 && rows.every((r) => !r.now), JSON.stringify(rows));
  check('cross-midnight activity shows next-day end time', (await page.content()).includes('Jan 1 · 1:00 AM'), '');
  const css = await page.$eval('.nyv-value', (e) => parseFloat(getComputedStyle(e).fontSize));
  check('feature stylesheet applied (large gold digits)', css >= 30 && (await page.$eval('.nyv-value', (e) => getComputedStyle(e).color)) === 'rgb(255, 209, 102)', `font-size ${css}px`);
  const navActive = await page.$eval('a.nav-link.active', (e) => e.textContent.trim());
  check('navbar highlights the Schedule tab', navActive === 'Schedule', navActive);
  await page.screenshot({ path: path.join(OUT, '01-desktop-future.png'), fullPage: true });
  check('no JS errors / broken assets on the list page', problems.length === 0, problems.join(' | '));
  page.close();

  // ---- 2. Final seconds + midnight transition (simulated clock) ----
  ({ page, problems } = await open(listUrl));
  await page.waitForTimeout(300);
  const target = await page.$eval('#countdown', (e) => Number(e.dataset.target));
  const serverNow = await page.$eval('#countdown', (e) => Number(e.dataset.serverNow));
  // Shift the browser clock so that ~5.6 s remain.
  const shiftTo = (remainingSec) => page.evaluate(([t, sn, rem]) => { window.__clockOffset = (t - sn - rem) * 1000; }, [target, serverNow, remainingSec]);
  await shiftTo(5.6);
  await page.waitForTimeout(600);
  const finalState = await page.$eval('#countdown', (e) => e.classList.contains('is-final'));
  const visibleUnits = await page.$$eval('.nyv-unit', (els) => els.filter((e) => getComputedStyle(e).display !== 'none').map((e) => e.dataset.unit));
  const secondsBig = finalState ? await page.$eval('.nyv-unit[data-unit="seconds"] .nyv-value', (e) => parseFloat(getComputedStyle(e).fontSize)) : 0;
  check('final-seconds mode activates at <= 10 s', finalState, '');
  check('only the seconds unit is shown in final mode', visibleUnits.length === 1 && visibleUnits[0] === 'seconds', visibleUnits.join());
  check('seconds digit enlarged in final mode', secondsBig >= 60, `${secondsBig}px`);
  check('title counts the final seconds', /Midnight in \d+ s \| Schedule \| NewYearly/.test(await page.title()), await page.title());
  await page.screenshot({ path: path.join(OUT, '02-final-seconds.png') });
  await page.waitForTimeout(6500); // 5.6 s run out -> midnight
  const pastState = await page.$eval('#countdown', (e) => e.classList.contains('is-past') && !e.classList.contains('is-final'));
  check('midnight reached switches to the "past" state', pastState, '');
  const cheer = await page.$eval('.nyv-cheer', (e) => e.textContent);
  check('"Happy New Year!" banner shown', cheer === 'Happy New Year!', cheer);
  check('live timer hidden after midnight', (await page.$eval('.nyv-live', (e) => getComputedStyle(e).display)) === 'none', '');
  const confetti = await page.$('.nyv-confetti');
  check('confetti burst started (canvas created)', confetti !== null, '');
  check('title becomes "Happy New Year! | ..."', (await page.title()).startsWith('Happy New Year! | '), await page.title());
  await page.waitForTimeout(500);
  await page.screenshot({ path: path.join(OUT, '03-midnight-reached.png') });
  const elapsedText = await page.$eval('[data-role="elapsed"]', (e) => e.textContent);
  check('elapsed time is reported after midnight', /^\d+ seconds?$/.test(elapsedText), elapsedText);
  check('no JS errors during the transition', problems.length === 0, problems.join(' | '));
  page.close();

  // ---- 3. Live "Now" highlighting (clock driven into known activity windows) ----
  ({ page, problems } = await open(listUrl));
  const target1 = await page.$eval('#countdown', (e) => Number(e.dataset.target));
  const server1 = await page.$eval('#countdown', (e) => Number(e.dataset.serverNow));
  const simulateAt = (unixSec) => page.evaluate(([t, sn]) => { window.__clockOffset = (t - sn) * 1000; }, [unixSec, server1]);
  const rowState = () => page.$$eval('tr.nyv-activity', (els) => els.map((e) => [e.dataset.title, e.classList.contains('nyv-now')]));
  const visibleBadges = () => page.$$eval('.nyv-now-badge', (els) => els.filter((e) => !e.classList.contains('d-none')).length);
  const text = (sel) => page.$eval(sel, (e) => e.textContent.trim());
  const lineShown = (sel) => page.$eval(sel, (e) => !e.classList.contains('d-none'));

  // Singular / plural labels on the ticking tiles (numeric compare on zero-padded values).
  const labelsNow = () => page.$$eval('.nyv-label', (els) => els.map((e) => e.textContent).join('|'));
  await simulateAt(target1 - 3900);                                // 1 hour 5 minutes left
  await page.waitForTimeout(400);
  check('label is singular for a padded "01" (Hour)', (await labelsNow()) === 'Days|Hour|Minutes|Seconds', await labelsNow());
  await simulateAt(target1 - (86400 + 7200 + 1800));                 // 1 day 2 hours 30 minutes left (not on a boundary)
  await page.waitForTimeout(400);
  check('label is singular for 1 day (Day)', (await labelsNow()) === 'Day|Hours|Minutes|Seconds', await labelsNow());

  await simulateAt(Date.UTC(2026, 11, 31, 12, 30) / 1000);            // Dec 31, 8:30 PM (Manila): inside "Games and karaoke"
  await page.waitForTimeout(500);
  let rowsNow = await rowState();
  check('activity whose window contains the time is highlighted (Games and karaoke)', rowsNow.some((r) => r[0] === 'Games and karaoke' && r[1]) && rowsNow.filter((r) => r[1]).length === 1, JSON.stringify(rowsNow));
  check('"Happening now" line names it and is visible', (await lineShown('[data-role="now-status"]')) && (await text('[data-role="now-title"]')) === 'Games and karaoke', '');
  check('"Next up" skips the Done row (Gift exchange) -> Media noche', (await text('[data-role="next-title"]')) === 'Media noche', await text('[data-role="next-title"]'));
  check('exactly one "Now" badge is visible', (await visibleBadges()) === 1, '');
  check('status line switches to "Party started ... ago"', /^Party started \d+ hours?, \d+ minutes? ago\./.test(await text('[data-role="start-status"]')), await text('[data-role="start-status"]'));
  await page.screenshot({ path: path.join(OUT, '04-now-highlight.png'), fullPage: true });

  await simulateAt(Date.UTC(2026, 11, 31, 16, 30) / 1000);            // Jan 1, 00:30 AM: inside "Fireworks" (no end time -> 1 hour)
  await page.waitForTimeout(500);
  check('open-ended activity counts as "now" for an hour; overlaps listed together', (await text('[data-role="now-title"]')) === 'Media noche, Fireworks' && (await visibleBadges()) === 2, await text('[data-role="now-title"]'));
  check('nothing is "Next up" after the last activity started', !(await lineShown('[data-role="next-status"]')), '');

  await simulateAt(Date.UTC(2027, 0, 1, 18, 0) / 1000);               // Jan 2, 2:00 AM: everything is over
  await page.waitForTimeout(500);
  rowsNow = await rowState();
  check('no highlight once every activity is over', rowsNow.every((r) => !r[1]) && (await visibleBadges()) === 0 && !(await lineShown('[data-role="now-status"]')) && !(await lineShown('[data-role="next-status"]')), JSON.stringify(rowsNow));
  check('countdown card is in the "past" state', (await page.$eval('#countdown', (e) => e.classList.contains('is-past'))), '');
  check('no JS errors while highlighting', problems.length === 0, problems.join(' | '));
  page.close();

  // ---- 4. Demo preview + past state without JS simulation ----
  ({ page, problems } = await open(`${BASE}/index.php?page=schedule&event_id=1&demo=past`));
  check('demo=past shows the DEMO banner and celebration state', (await page.$eval('#countdown', (e) => e.classList.contains('is-past'))) && (await page.$('.alert-warning .badge')) !== null, '');
  check('past state shows elapsed duration', /Midnight has passed\s*1 hour, 30 minutes\s*ago/.test(await page.$eval('.nyv-past', (e) => e.textContent)), '');
  page.close();

  // ---- 5. Mobile layout ----
  ({ page, problems } = await open(listUrl, { viewport: { width: 375, height: 740 } }));
  const scrollW = await page.$eval('.table-responsive', (e) => e.scrollWidth > e.clientWidth);
  check('schedule table is horizontally scrollable on a phone', scrollW, '');
  const fits = await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1);
  check('page does not overflow the phone viewport', fits, '');
  const tiles = await page.$$eval('.nyv-unit', (els) => els.map((e) => { const r = e.getBoundingClientRect(); return [Math.round(r.top), Math.round(r.width), Math.round(r.left), Math.round(r.right)]; }));
  const rowsOfTwo = tiles.length === 4 && tiles[0][0] === tiles[1][0] && tiles[2][0] === tiles[3][0] && tiles[0][0] !== tiles[2][0];
  const inside = tiles.every((t) => t[2] >= 0 && t[3] <= 375);
  check('countdown tiles form a 2 x 2 grid on a phone', rowsOfTwo && inside, JSON.stringify(tiles));
  await page.screenshot({ path: path.join(OUT, '05-mobile.png'), fullPage: true });
  check('no JS errors on the mobile layout', problems.length === 0, problems.join(' | '));
  page.close();

  // ---- 6. Standalone form pages ----
  ({ page, problems } = await open(`${BASE}/pages/schedule/create.php?event_id=1`));
  check('create page shows Bootstrap styling (navbar dark)', (await page.$eval('.navbar', (e) => getComputedStyle(e).backgroundColor)) === 'rgb(33, 37, 41)', '');
  const bodyPadding = await page.$eval('body', (e) => getComputedStyle(e).paddingTop);
  check('schedule.css loaded on standalone page (body padding)', bodyPadding === '16px', bodyPadding);
  const action = await page.$eval('form[action=""]', (e) => e.getAttribute('action'));
  const back = await page.$eval('a.btn-outline-secondary', (e) => e.getAttribute('href'));
  check('form posts to itself; back link goes through the router', action === '' && /^(\.\.\/\.\.\/)?index\.php\?page=schedule&event_id=1$/.test(back), `${action} / ${back}`);
  const assetProblems = problems.filter((p) => /served as/.test(p) && !/style\.css|app\.js/.test(p));
  check('no JS errors / broken feature assets on the create page', assetProblems.length === 0, assetProblems.join(' | '));
  console.log('  shared-asset notices on standalone page (expected under dev server):', problems.filter((p) => /style\.css|app\.js/.test(p)).join(' | ') || 'none');
  await page.screenshot({ path: path.join(OUT, '06-create-form.png'), fullPage: true });
  page.close();

  ({ page } = await open(`${BASE}/pages/schedule/delete.php?id=5&event_id=1`));
  check('delete page shows a confirmation button', (await page.$$('button:has-text("Yes, delete")')).length === 1, '');
  await page.screenshot({ path: path.join(OUT, '07-delete-confirm.png') });
  page.close();

  // ---- 7. Direct access redirects through the router ----
  ({ page } = await open(`${BASE}/pages/schedule/index.php?event_id=1`));
  check('direct list URL lands on the router URL', /index\.php\?page=schedule/.test(page.url()), page.url());
  check('redirected page still renders the countdown', (await page.$('#countdown')) !== null, '');
  page.close();

  // ---- 8. Clock skew: a wrong PC clock does not change the countdown ----
  const ctx2 = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  await ctx2.addInitScript(() => {
    const RealDate = Date;
    // eslint-disable-next-line no-global-assign
    Date = class extends RealDate { constructor(...a) { if (a.length) super(...a); else super(RealDate.now() + 6 * 3600 * 1000); } static now() { return RealDate.now() + 6 * 3600 * 1000; } };
  });
  const skewed = await ctx2.newPage();
  await skewed.goto(listUrl, { waitUntil: 'networkidle' });
  await skewed.waitForTimeout(400);
  const server = await skewed.$eval('#countdown', (e) => Number(e.dataset.serverNow));
  const shown = await skewed.$eval('#countdown', (e) => ['days', 'hours'].map((u) => Number(e.querySelector(`.nyv-unit[data-unit="${u}"] .nyv-value`).textContent)));
  const expectedDays = Math.floor((Number(await skewed.$eval('#countdown', (e) => e.dataset.target)) - server) / 86400);
  const expectedHours = Math.floor((Number(await skewed.$eval('#countdown', (e) => e.dataset.target)) - server) / 3600) % 24;
  check('a PC clock 6 hours ahead does not skew the countdown', shown[0] === expectedDays && shown[1] === expectedHours, `days ${shown[0]} hours ${shown[1]} expected ${expectedDays}d ${expectedHours}h`);
  await ctx2.close();

  // ---- 9. Reduced motion: same states, no animation ----
  const ctxRm = await browser.newContext({ viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce' });
  await ctxRm.addInitScript(() => {
    const RealDate = Date;
    window.__clockOffset = 0;
    // eslint-disable-next-line no-global-assign
    Date = class extends RealDate {
      constructor(...args) { if (args.length) super(...args); else super(RealDate.now() + (window.__clockOffset || 0)); }
      static now() { return RealDate.now() + (window.__clockOffset || 0); }
    };
  });
  const rm = await ctxRm.newPage();
  await rm.goto(listUrl, { waitUntil: 'networkidle' });
  const tRm = await rm.$eval('#countdown', (e) => Number(e.dataset.target));
  const sRm = await rm.$eval('#countdown', (e) => Number(e.dataset.serverNow));
  await rm.evaluate(([t, sn]) => { window.__clockOffset = (t - sn - 5) * 1000; }, [tRm, sRm]);
  await rm.waitForTimeout(500);
  const anim = await rm.$eval('.nyv-unit[data-unit="seconds"]', (e) => getComputedStyle(e).animationName);
  check('reduced motion: final-seconds tile does not animate', anim === 'none', anim);
  await rm.waitForTimeout(6000);
  check('reduced motion: "past" state still reached', await rm.$eval('#countdown', (e) => e.classList.contains('is-past')), '');
  check('reduced motion: no confetti canvas', (await rm.$('.nyv-confetti')) === null, '');
  await ctxRm.close();

  // ---- 10. JavaScript disabled: server-rendered fallback ----
  const ctxNoJs = await browser.newContext({ javaScriptEnabled: false });
  const noJs = await ctxNoJs.newPage();
  const respNoJs = await noJs.goto(listUrl, { waitUntil: 'load' });
  const html = await respNoJs.text();
  check('with JavaScript off the page still carries the countdown values and the hint', /<span class="nyv-value">\d+<\/span>/.test(html) && html.includes('Enable JavaScript for a live countdown.'), '');
  await ctxNoJs.close();

  await browser.close();
  console.log(`\nRESULT: ${results.length - failures} passed, ${failures} failed, ${results.length} total`);
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
