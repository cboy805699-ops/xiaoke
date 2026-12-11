// 量化对比 home 与 message/list 底栏按钮像素位置 + 页面内容区宽度
const { chromium } = require('playwright');
const BASE = 'http://127.0.0.1:8910';
const USER = 'ui_align_adm_.' + Math.random().toString(36).slice(2, 6);

(async () => {
  // 建临时管理员
  const { execSync } = require('child_process');
  const adminUser = execSync(
    'D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe qa_probe/align_admin.php create',
    { encoding: 'utf8' }
  ).trim();
  console.log('temp admin:', adminUser);

  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await ctx.newPage();

  await page.goto(BASE + '/v2.php?_r=auth/login&tenant=demo', { waitUntil: 'networkidle' });
  await page.fill('input[name="username"]', adminUser);
  await page.fill('input[name="password"]', 'align_pass_123');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('button[type="submit"], button:has-text("登录"), input[type="submit"]'),
  ]);

  for (const [tag, route] of [['home', 'portal%2Fhome'], ['msg', 'portal%2Fmessage%2Flist']]) {
    await page.goto(BASE + '/v2.php?_r=' + route, { waitUntil: 'networkidle' });
    const data = await page.evaluate(() => {
      const nav = document.querySelector('.footer-nav');
      const nr = nav ? nav.getBoundingClientRect() : null;
      const items = [...document.querySelectorAll('.footer-nav .footer-item')].map(a => {
        const r = a.getBoundingClientRect();
        const span = a.querySelector('span');
        return { label: span ? span.textContent.trim() : '?', x: Math.round(r.x), w: Math.round(r.width), cx: Math.round(r.x + r.width / 2) };
      });
      // 内容主容器
      const main = document.querySelector('.hs-page > .container, .lp, .content .container, .content');
      const mr = main ? main.getBoundingClientRect() : null;
      return {
        nav: nr ? { x: Math.round(nr.x), w: Math.round(nr.width) } : null,
        items,
        content: mr ? { x: Math.round(mr.x), w: Math.round(mr.width) } : null,
        bodyClass: document.body.className,
      };
    });
    console.log('====', tag, '==== body:', data.bodyClass);
    console.log('nav:', JSON.stringify(data.nav), ' content:', JSON.stringify(data.content));
    console.log('items:', JSON.stringify(data.items));
  }

  await browser.close();

  // 清理临时管理员
  execSync(
    'D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe qa_probe/align_admin.php clean',
    { encoding: 'utf8' }
  );
  console.log('DONE');
})().catch(e => { console.error(e); process.exit(1); });
