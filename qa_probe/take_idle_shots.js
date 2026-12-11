// 久未上课页 UI 截图：学员列表页头入口 + idle 整页
const { chromium } = require('playwright');
const fs = require('fs');
const BASE = 'http://127.0.0.1:8910';
const USER = fs.readFileSync(process.env.TEMP + '/shot_user.txt', 'utf8').trim();
const OUT = __dirname + '/switch_shots';

(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await ctx.newPage();

  await page.goto(BASE + '/v2.php?_r=auth/login&tenant=demo', { waitUntil: 'networkidle' });
  await page.fill('input[name="username"]', USER);
  await page.fill('input[name="password"]', 'shot_pass_123');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('button[type="submit"], button:has-text("登录"), input[type="submit"]'),
  ]);

  // 1) 学员列表页头（入口按钮）
  await page.goto(BASE + '/v2.php?_r=student', { waitUntil: 'networkidle' });
  const head = page.locator('.page-title-box.sl-head');
  if (await head.count()) {
    await page.screenshot({ path: OUT + '/5-student-list-head.png', clip: { x: 0, y: 0, width: 1440, height: 220 } });
    console.log('shot head ok');
  }

  // 2) 久未上课页整页
  await page.goto(BASE + '/v2.php?_r=student%2Fidle&days=30', { waitUntil: 'networkidle' });
  await page.screenshot({ path: OUT + '/6-idle-page-full.png', fullPage: true });
  const table = page.locator('table.xk-table');
  console.log('idle table rows:', await table.locator('tbody tr').count());
  console.log('DONE');
  await browser.close();
})().catch(e => { console.error(e); process.exit(1); });
