// 三处开关页面截图：course/class-times、mc/edit、mc/view（如有任务）
// 用临时管理员 ui_shot_adm_.8727 / shot_pass_123，截图存 qa_probe/switch_shots/
const { chromium } = require('playwright');

const BASE = 'http://127.0.0.1:8910';
const USER = 'ui_shot_adm_.8727';
const PASS = 'shot_pass_123';
const OUT = __dirname + '/switch_shots';

(async () => {
  const fs = require('fs');
  fs.mkdirSync(OUT, { recursive: true });
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  const page = await ctx.newPage();

  // 登录
  await page.goto(BASE + '/v2.php?_r=auth/login&tenant=demo', { waitUntil: 'networkidle' });
  await page.fill('input[name="username"]', USER);
  await page.fill('input[name="password"]', PASS);
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('button[type="submit"], button:has-text("登录"), input[type="submit"]'),
  ]);
  console.log('logged in:', page.url());

  // 1) 课次管理（调课确认开关）
  await page.goto(BASE + '/v2.php?_r=course%2Fclass-times', { waitUntil: 'networkidle' });
  const sw1 = page.locator('.xk-switch').first();
  if (await sw1.count()) {
    await sw1.scrollIntoViewIfNeeded();
    await page.screenshot({ path: OUT + '/1-class-times-switch.png', clip: undefined, fullPage: false });
    // 聚焦开关附近区域
    const box = await sw1.boundingBox();
    if (box) {
      await page.screenshot({ path: OUT + '/1-class-times-switch-zoom.png', clip: { x: Math.max(0, box.x - 260), y: Math.max(0, box.y - 90), width: 640, height: 220 } });
    }
    console.log('shot 1 ok');
  } else console.log('shot 1: no .xk-switch found');

  // 2) MC 编辑（记分后消息提醒学生）
  await page.goto(BASE + '/v2.php?_r=mc%2Fedit', { waitUntil: 'networkidle' });
  const sw2 = page.locator('.xk-switch').first();
  if (await sw2.count()) {
    await sw2.scrollIntoViewIfNeeded();
    const box2 = await sw2.boundingBox();
    if (box2) {
      await page.screenshot({ path: OUT + '/2-mc-edit-switch-zoom.png', clip: { x: Math.max(0, box2.x - 300), y: Math.max(0, box2.y - 90), width: 680, height: 220 } });
    }
    await page.screenshot({ path: OUT + '/2-mc-edit-full.png' });
    console.log('shot 2 ok');
  } else console.log('shot 2: no .xk-switch found');

  // 3) MC 查看页（记分发消息给学生）——先从列表找任务 id
  await page.goto(BASE + '/v2.php?_r=mc', { waitUntil: 'networkidle' });
  const viewLink = page.locator('a[href*="mc%2Fview"], a[href*="mc/view"]').first();
  if (await viewLink.count()) {
    await viewLink.click();
    await page.waitForLoadState('networkidle');
    const sw3 = page.locator('.xk-switch').first();
    if (await sw3.count()) {
      await sw3.scrollIntoViewIfNeeded();
      const box3 = await sw3.boundingBox();
      if (box3) {
        await page.screenshot({ path: OUT + '/3-mc-view-switch-zoom.png', clip: { x: Math.max(0, box3.x - 300), y: Math.max(0, box3.y - 90), width: 680, height: 220 } });
      }
      console.log('shot 3 ok');
    } else console.log('shot 3: no .xk-switch on view page');
  } else {
    await page.screenshot({ path: OUT + '/3-mc-list-empty.png' });
    console.log('shot 3: no task link, saved list');
  }

  // 4) 对照：打卡任务列表原有 ctl-switch
  await page.goto(BASE + '/v2.php?_r=checkin', { waitUntil: 'networkidle' });
  const sw4 = page.locator('.ctl-switch').first();
  if (await sw4.count()) {
    await sw4.scrollIntoViewIfNeeded();
    const box4 = await sw4.boundingBox();
    if (box4) {
      await page.screenshot({ path: OUT + '/4-checkin-ctl-switch-zoom.png', clip: { x: Math.max(0, box4.x - 280), y: Math.max(0, box4.y - 90), width: 640, height: 220 } });
    }
    console.log('shot 4 ok');
  } else console.log('shot 4: no .ctl-switch (无任务或未登录?)');

  await browser.close();
  console.log('DONE');
})().catch(e => { console.error(e); process.exit(1); });
