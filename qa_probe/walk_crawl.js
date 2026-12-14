// walk_crawl：全站走查②——双视口(1440/390)逐页截图+五类检查，产出 walk_data.json
// 检查项：横向溢出 / JS 报错 / 同源请求失败(>=400) / PHP Warning|Notice|Fatal 落页 / 空内容
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const INV = JSON.parse(fs.readFileSync(__dirname + '/walk_inventory_out.json', 'utf8'));
const OUT = 'D:/xiaoke1/qa_probe/walk_shots';
fs.mkdirSync(OUT, { recursive: true });

const BODY_ERR = /(?:Warning|Notice|Fatal error|Deprecated|Parse error):\s|\bUndefined (?:variable|index|offset|property)\b/i;
const BLACKLIST_TXT = /请先登录|登录页/;

(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const findings = [];
  const visited = [];

  async function login(ctxUser) {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await ctx.newPage();
    await page.goto(INV.base + '/v2.php?_r=auth/login&tenant=demo', { waitUntil: 'networkidle' });
    await page.fill('input[name="username"]', ctxUser.username);
    await page.fill('input[name="password"]', ctxUser.password);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('button[type="submit"]')]);
    return { ctx, page };
  }

  // 预登录三角色（每个角色一个 context，cookie 独立）
  const sessions = {};
  for (const [tag, acc] of Object.entries(INV.accounts)) {
    sessions[tag] = await login(acc);
  }

  async function crawlOne(route, tag) {
    const { ctx, page } = sessions[tag];
    let url = INV.base + '/v2.php?_r=' + encodeURIComponent(route.plugin + (route.path === '/' ? '' : route.path));
    // 参数路由：逐候选替换 {xxx}
    const pm = route.path.match(/\{[^}]+\}/);
    let paramTried = null;
    if (pm) {
      for (const cand of INV.candidates) {
        const u2 = INV.base + '/v2.php?_r=' + encodeURIComponent(route.plugin + route.path.replace(pm[0], String(cand)));
        const res = await probe(page, u2, false);
        if (res.ok) {
          url = u2;
          paramTried = cand;
          break;
        }
      }
      if (paramTried === null) {
        visited.push({ ...route, role: tag, status: 'param-unresolved' });
        return;
      }
    }
    for (const vp of [{ tag: 'd', width: 1440, height: 900 }, { tag: 'm', width: 390, height: 844 }]) {
      const page2 = vp.tag === 'd' ? page : await ctx.newPage();
      if (vp.tag === 'm') { await page2.setViewportSize({ width: vp.width, height: vp.height }); }
      const res = await probe(page2, url, true, route, vp.tag);
      if (res) { /* findings pushed inside */ }
      if (vp.tag === 'm') { await page2.close(); }
    }
    visited.push({ ...route, role: tag, url, status: 'ok' });
  }

  async function probe(page, url, full, route, vp) {
    const errors = [];
    const badReq = [];
    const onErr = (e) => errors.push(String(e).slice(0, 160));
    const onResp = (r) => {
      try {
        const u = new URL(r.url());
        if (u.origin === INV.base && r.status() >= 400) badReq.push(r.status() + ' ' + u.pathname);
      } catch (e) {}
    };
    page.on('pageerror', onErr);
    page.on('response', onResp);
    let status = 0, finalUrl = '', html = '', bodyText = '';
    try {
      const resp = await page.goto(url, { waitUntil: 'networkidle', timeout: 25000 });
      status = resp ? resp.status() : 0;
      finalUrl = page.url();
      await page.waitForTimeout(250);
      html = await page.content();
      bodyText = await page.evaluate(() => document.body ? document.body.innerText.trim() : '');
    } catch (e) {
      errors.push('goto: ' + String(e).slice(0, 160));
    }
    page.off('pageerror', onErr);
    page.off('response', onResp);

    const isLogin = /_r=auth%2Flogin|_r=auth\/login/.test(finalUrl);
    const is403 = bodyText.includes('403') && bodyText.length < 400;
    if (!full) {
      return { ok: !isLogin && !is403 && status === 200 && errors.length === 0 };
    }
    const probs = [];
    if (isLogin) probs.push('跳转登录页（该角色无权/会话失效）');
    if (is403) probs.push('403 拒绝');
    const phpErr = html.match(BODY_ERR);
    if (phpErr) probs.push('PHP 报错落页: ' + phpErr[0].trim().slice(0, 80));
    if (errors.length) probs.push('JS/加载异常: ' + errors[0]);
    if (badReq.length) probs.push('请求失败: ' + badReq.slice(0, 3).join('; '));
    // 横向溢出
    try {
      const ov = await page.evaluate(() => {
        const cw = document.documentElement.clientWidth;
        const sw = document.documentElement.scrollWidth;
        if (sw <= cw + 1) return null;
        const worst = new Set();
        document.querySelectorAll('body *').forEach((el) => {
          const r = el.getBoundingClientRect();
          const st = getComputedStyle(el);
          if ((st.display === 'none' || st.visibility === 'hidden') || (r.width === 0 && r.height === 0)) return;
          if (r.right > cw + 1 || r.left < -1) worst.add(el.tagName.toLowerCase() + '.' + [...el.classList].slice(0, 2).join('.'));
        });
        return { cw, sw, els: [...worst].slice(0, 5) };
      });
      if (ov) probs.push(`横向溢出(${ov.sw}>${ov.cw}): ${ov.els.join(', ')}`);
    } catch (e) {}
    if (!isLogin && bodyText.length < 30) probs.push('内容近乎为空(' + bodyText.length + '字)');
    if (probs.length) {
      const key = (route.plugin + route.path).replace(/[^a-z0-9]+/gi, '_').slice(0, 60);
      const shot = OUT + '/' + key + '_' + vp + '.png';
      await page.screenshot({ path: shot, fullPage: true }).catch(() => {});
      findings.push({ route: route.plugin + route.path, role: vp === 'd' ? undefined : undefined, viewport: vp, url, probs, shot });
    }
  }

  // 主循环：每路由先 admin，跳登录/403 再 tea/stu
  for (const route of INV.routes) {
    let done = false;
    for (const tag of ['adm', 'tea', 'stu']) {
      const { page } = sessions[tag];
      const u = INV.base + '/v2.php?_r=' + encodeURIComponent(route.plugin + (route.path === '/' ? '' : route.path));
      const res = await probe(page, u, false);
      if (res.ok) {
        await crawlOne(route, tag);
        done = true;
        break;
      }
    }
    if (!done) visited.push({ ...route, status: 'all-roles-denied' });
    process.stdout.write('.');
  }
  console.log('');

  fs.writeFileSync('D:/xiaoke1/qa_probe/walk_data.json', JSON.stringify({ findings, visited }, null, 1), 'utf8');
  console.log('routes=' + INV.routes.length + ' visited=' + visited.length + ' findings=' + findings.length);
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
