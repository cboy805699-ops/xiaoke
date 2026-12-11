// 量化学生列表页头布局：+号按钮/久未上课按钮/会员按钮位置与尺寸
const { chromium } = require('playwright');
const fs = require('fs');
const BASE = 'http://127.0.0.1:8910';
const USER = fs.readFileSync(process.env.TEMP + '/shot_user.txt', 'utf8').trim();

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
  const data = await page.evaluate(() => {
    const pick = (sel) => {
      const el = document.querySelector(sel);
      if (!el) return null;
      const r = el.getBoundingClientRect();
      const cs = getComputedStyle(el);
      return { x: Math.round(r.x), y: Math.round(r.y), w: Math.round(r.width), h: Math.round(r.height), bg: cs.backgroundColor, radius: cs.borderRadius, text: el.textContent.trim().slice(0, 20) };
    };
    return {
      add: pick('.sl-head .page-title-btn-add'),
      idleBtn: pick('.xk-btn-head'),
      member: pick('.sl-member-btn'),
      actions: pick('.page-title-actions'),
      titleRow: pick('.page-title-row'),
      // 表格首行部分列宽
      ths: [...document.querySelectorAll('.sl-card table th')].slice(0, 8).map(t => { const r = t.getBoundingClientRect(); return { t: t.textContent.trim(), w: Math.round(r.width) }; }),
    };
  });
  console.log(JSON.stringify(data, null, 1));
  await browser.close();
})().catch(e => { console.error(e); process.exit(1); });
