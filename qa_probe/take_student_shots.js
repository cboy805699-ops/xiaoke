// 学生列表重排后截图（整页）
const { chromium } = require('playwright');
const fs = require('fs');
const BASE = 'http://127.0.0.1:8910';
const USER = fs.readFileSync(process.env.TEMP + '/shot_user.txt', 'utf8').trim();
const OUT = __dirname + '/switch_shots';

(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const page = await (await browser.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
  await page.goto(BASE + '/v2.php?_r=auth/login&tenant=demo', { waitUntil: 'networkidle' });
  await page.fill('input[name="username"]', USER);
  await page.fill('input[name="password"]', 'shot_pass_123');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('button[type="submit"], button:has-text("登录"), input[type="submit"]'),
  ]);
  await page.goto(BASE + '/v2.php?_r=student', { waitUntil: 'networkidle' });
  await page.screenshot({ path: OUT + '/7-student-list-new.png', fullPage: true });
  const rows = await page.locator('.sl-table tbody tr').count();
  console.log('table rows:', rows);
  // 更多菜单展开态截图
  const moreBtn = page.locator('.sl-more-btn').first();
  if (await moreBtn.count()) {
    await moreBtn.click();
    await page.waitForTimeout(300);
    await page.screenshot({ path: OUT + '/8-student-more-open.png', fullPage: false });
    console.log('more menu shot ok');
  }
  await browser.close();
  console.log('DONE');
})().catch(e => { console.error(e); process.exit(1); });
