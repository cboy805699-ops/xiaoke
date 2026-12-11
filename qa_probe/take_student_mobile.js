// 学生列表手机视口(390x844)截图 + 溢出量化诊断
const { chromium } = require('playwright');
const fs = require('fs');
const BASE = 'http://127.0.0.1:8910';
const USER = fs.readFileSync(process.env.TEMP + '/shot_user.txt', 'utf8').trim();
const OUT = __dirname + '/switch_shots';

(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const ctx = await browser.newContext({
    viewport: { width: 390, height: 844 },
    deviceScaleFactor: 2,
    isMobile: true,
    hasTouch: true,
    userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 16_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.0 Mobile/15E148 Safari/604.1',
  });
  const page = await ctx.newPage();
  await page.goto(BASE + '/v2.php?_r=auth/login&tenant=demo', { waitUntil: 'networkidle' });
  await page.fill('input[name="username"]', USER);
  await page.fill('input[name="password"]', 'shot_pass_123');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('button[type="submit"], button:has-text("登录"), input[type="submit"]'),
  ]);
  await page.goto(BASE + '/v2.php?_r=student', { waitUntil: 'networkidle' });
  await page.waitForTimeout(400);
  await page.screenshot({ path: OUT + '/m1-student-mobile.png', fullPage: true });

  const diag = await page.evaluate(() => {
    const vw = document.documentElement.clientWidth; // 390 基准；innerWidth 会被横向溢出撑大
    const out = { vw, innerW: window.innerWidth, scrollW: document.documentElement.scrollWidth, offenders: [], widest: [], key: {} };
    const sel = (el) => {
      const cls = (el.classList && el.classList.length) ? '.' + [...el.classList].slice(0, 2).join('.') : '';
      return el.tagName.toLowerCase() + cls;
    };
    document.querySelectorAll('body *').forEach((el) => {
      const r = el.getBoundingClientRect();
      if (r.width === 0 && r.height === 0) return;
      const st = getComputedStyle(el);
      if (st.display === 'none' || st.visibility === 'hidden') return;
      if (r.right > vw + 1 || r.left < -1) {
        out.offenders.push({ sel: sel(el), left: Math.round(r.left), right: Math.round(r.right), w: Math.round(r.width) });
      }
    });
    // 去重：同 sel 只保留最宽一条
    const seen = {};
    out.offenders = out.offenders.filter((o) => {
      const k = o.sel + '|' + o.left + '|' + o.right;
      if (seen[k]) return false;
      seen[k] = 1;
      return true;
    });
    out.offenders.sort((a, b) => b.right - a.right);
    out.offenders = out.offenders.slice(0, 25);
    // 最宽元素 Top10（不限溢出，帮助定位宽度来源）
    const all = [];
    document.querySelectorAll('body *').forEach((el) => {
      const r = el.getBoundingClientRect();
      if (r.width > 0) all.push({ sel: sel(el), w: Math.round(r.width), right: Math.round(r.right) });
    });
    all.sort((a, b) => b.right - a.right);
    const seen2 = {};
    out.widest = all.filter((o) => (seen2[o.sel] ? false : (seen2[o.sel] = 1, true))).slice(0, 10);
    const pick = (q) => {
      const el = document.querySelector(q);
      if (!el) return null;
      const r = el.getBoundingClientRect();
      return { w: Math.round(r.width), x: Math.round(r.left), right: Math.round(r.right) };
    };
    ['.content', '.header', '.page-title-bar', '.page-title-btn-add', '.sl-search', '.sl-table', '.sl-batch', '.pagination', '.xk-footer-nav'].forEach((q) => {
      out.key[q] = pick(q);
    });
    return out;
  });
  console.log(JSON.stringify(diag, null, 1));
  await browser.close();
  console.log('DONE');
})().catch((e) => { console.error(e); process.exit(1); });
