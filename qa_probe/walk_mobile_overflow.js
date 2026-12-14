// 手机端(390px)溢出复检：mc×3 / menus / subscribe —— 方案A落地验证
const { chromium } = require('playwright');
const fs = require('fs');
const INV = JSON.parse(fs.readFileSync(__dirname + '/walk_inventory_out.json', 'utf8'));
const ADM = INV.accounts.adm;

const BASE = 'http://127.0.0.1:8910';
const PAGES = [
  ['mc', 'mc'],
  ['mc_edit', 'mc/edit/1'],
  ['mc_view', 'mc/view/1'],
  ['menus', 'system/menus'],
  ['subscribe', 'system/subscribe'],
];

(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const page = await ctx.newPage();
  await page.goto(BASE + '/v2.php?_r=auth/login&tenant=demo', { waitUntil: 'networkidle' });
  await page.fill('input[name="username"]', ADM.username);
  await page.fill('input[name="password"]', ADM.password);
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }).catch(() => {}), page.click('button[type="submit"]')]);

  let fails = 0;
  for (const [tag, route] of PAGES) {
    await page.goto(BASE + '/v2.php?_r=' + encodeURIComponent(route), { waitUntil: 'networkidle' });
    const m = await page.evaluate(() => {
      const d = document.documentElement;
      return { scrollW: d.scrollWidth, clientW: d.clientWidth };
    });
    const ok = m.scrollW <= m.clientW;
    if (!ok) fails++;
    console.log((ok ? '  ✓ ' : '  ✗ ') + tag + ' scrollW=' + m.scrollW + ' clientW=' + m.clientW);
  }
  console.log(fails === 0 ? '\n[mobile-overflow] ALL PASS' : '\n[mobile-overflow] FAILS: ' + fails);
  await browser.close();
  process.exit(fails === 0 ? 0 : 1);
})();
