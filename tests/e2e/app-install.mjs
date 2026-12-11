// "Get the app" checks + screenshots: iPhone (WebKit 390×844, Safari and Chrome), Android (Chromium 390×844), desktop.
// node tests/e2e/app-install.mjs <outdir>   (dev server; customer login from ~/.secrets-dev; needs a published release)
import { chromium, webkit } from 'playwright-core';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';

const BASE = process.env.SMOKE_BASE ?? 'http://127.0.0.1:8098';
const out = process.argv[2] ?? `${homedir()}/reports/app-install`;
const line = readFileSync(`${homedir()}/.secrets-dev`, 'utf8').split('\n').find((l) => l.startsWith('diya.patel@'));
const [email, password] = line.split('=');
mkdirSync(out, { recursive: true });

const UA = {
    iosSafari: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
    iosChrome: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/131.0.6778.73 Mobile/15E148 Safari/604.1',
    android: 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36',
    androidApp: 'Mozilla/5.0 (Linux; Android 14; Pixel 8; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0 Mobile Safari/537.36 MsgCRMApp/1.0.3+10003',
};
const results = [];
const ok = (name, pass, info = '') => results.push({ name, pass: !!pass, info });

async function session(browser, opts, { standalone = false } = {}) {
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3, isMobile: true, hasTouch: true, ...opts });
    if (standalone) await ctx.addInitScript(() => Object.defineProperty(navigator, 'standalone', { get: () => true }));
    const p = await ctx.newPage();
    const errors = [];
    p.on('pageerror', (e) => errors.push(String(e).slice(0, 200)));
    return { ctx, p, errors };
}
// One real login (the login form is rate-limited); every other context reuses its session cookie.
let state = null;
async function signIn(browser) {
    const ctx = await browser.newContext();
    const p = await ctx.newPage();
    await p.goto(BASE + '/login', { waitUntil: 'networkidle' });
    await p.fill('input[name=email]', email);
    await p.fill('input[name=password]', password);
    await Promise.all([p.waitForURL((u) => !u.pathname.startsWith('/login'), { waitUntil: 'commit' }), p.click('button[type=submit]')]);
    await p.waitForLoadState('networkidle');
    state = { cookies: (await ctx.storageState()).cookies, origins: [] };
    await ctx.close();
}
async function login(p) {
    await p.context().addCookies(state.cookies);
    await p.goto(BASE + '/dashboard', { waitUntil: 'networkidle' });
}
const shot = (p, name, full = false) => p.screenshot({ path: `${out}/${name}.png`, fullPage: full });
const order = (p) => p.evaluate(() => [...document.querySelectorAll('[data-test=get-app-card] [data-test^=get-app-]')].map((e) => e.getAttribute('data-test')).filter((t) => t !== 'get-app-qr'));

const wk = await webkit.launch();
const cr = await chromium.launch({ args: ['--no-sandbox'] });
await signIn(cr);

// 1. iPhone Safari (WebKit)
{
    const { ctx, p, errors } = await session(wk, { userAgent: UA.iosSafari });
    await p.goto(BASE + '/app', { waitUntil: 'networkidle' });
    const first = await p.evaluate(() => document.querySelector('[data-test=app-iphone], [data-test=app-android]')?.getAttribute('data-test'));
    ok('iPhone /app: iPhone section first', first === 'app-iphone', first);
    await shot(p, '01-iphone-app-page', true);

    await login(p);
    await p.waitForSelector('[data-test=ios-install-sheet]', { timeout: 6000 }).catch(() => null);
    ok('iPhone Safari: install sheet shows once', await p.isVisible('[data-test=ios-install-sheet]'));
    ok('iPhone Safari: sheet has the 3 steps', (await p.locator('[data-test=ios-install-sheet] [data-test=ios-steps] > li').count()) === 3);
    await shot(p, '02-iphone-install-sheet');
    await p.click('[data-test=ios-install-close]');
    await p.waitForTimeout(500);
    ok('iPhone: card puts "Add to iPhone home screen" first', JSON.stringify(await order(p)) === JSON.stringify(['get-app-ios', 'get-app-android']), JSON.stringify(await order(p)));
    await p.locator('[data-test=get-app-card]').scrollIntoViewIfNeeded();
    await shot(p, '03-iphone-dashboard-card');
    await p.reload({ waitUntil: 'networkidle' });
    await p.waitForTimeout(3200);
    ok('iPhone Safari: sheet not shown a second time', !(await p.isVisible('[data-test=ios-install-sheet]')));
    await p.click('[data-test=get-app-ios]');
    await p.waitForSelector('[data-test=ios-install-sheet]');
    ok('iPhone: card button opens the guide', true);
    await shot(p, '04-iphone-guide-from-card');
    ok('iPhone Safari: no page errors', errors.length === 0, errors.join(' | '));
    await ctx.close();
}

// 2. iPhone Chrome (WebKit, CriOS): must say "open in Safari"
{
    const { ctx, p } = await session(wk, { userAgent: UA.iosChrome });
    await p.goto(BASE + '/app', { waitUntil: 'networkidle' });
    ok('iPhone Chrome /app: "open in Safari" shown', await p.isVisible('[data-test=ios-open-safari]'));
    await shot(p, '05-iphone-chrome-open-in-safari');
    await login(p);
    await p.waitForSelector('[data-test=ios-install-sheet]', { timeout: 6000 }).catch(() => null);
    ok('iPhone Chrome: sheet says open in Safari', await p.isVisible('[data-test=ios-install-sheet] [data-test=ios-open-safari]'));
    await shot(p, '06-iphone-chrome-sheet');
    await ctx.close();
}

// 3. iPhone home-screen app (standalone): no card, no sheet, tab bar there
{
    const { ctx, p } = await session(wk, { userAgent: UA.iosSafari }, { standalone: true });
    await login(p);
    await p.waitForTimeout(3200);
    ok('Standalone: no card', !(await p.isVisible('[data-test=get-app-card]')));
    ok('Standalone: no install sheet', !(await p.isVisible('[data-test=ios-install-sheet]')));
    ok('Standalone: bottom tab bar visible', await p.isVisible('[data-test=mobile-tab-bar]'));
    await p.click('[data-test=mobile-tab-bar] a[href="/contacts"]');
    await p.waitForURL(/\/contacts/);
    ok('Standalone: tab bar navigates', true);
    await shot(p, '07-iphone-standalone-contacts');
    const meta = await p.evaluate(() => ({
        vp: document.querySelector('meta[name=viewport]')?.getAttribute('content'),
        bar: document.querySelector('meta[name=apple-mobile-web-app-status-bar-style]')?.getAttribute('content'),
        capable: document.querySelector('meta[name=apple-mobile-web-app-capable]')?.getAttribute('content'),
        icon: document.querySelector('link[rel=apple-touch-icon]')?.getAttribute('href'),
        splash: document.querySelectorAll('link[rel=apple-touch-startup-image]').length,
    }));
    ok('iPhone meta tags', meta.vp?.includes('viewport-fit=cover') && meta.bar === 'black-translucent' && meta.capable === 'yes' && meta.icon && meta.splash === 12, JSON.stringify(meta));
    const m = await (await p.request.get(BASE + '/manifest.webmanifest')).json();
    ok('Manifest: MsgCRM, /dashboard, standalone', m.name === 'MsgCRM' && m.start_url === '/dashboard' && m.display === 'standalone', `${m.name} ${m.start_url} ${m.display}`);
    await ctx.close();
}

// 4. Android phone (Chromium)
{
    const { ctx, p, errors } = await session(cr, { userAgent: UA.android });
    await p.goto(BASE + '/app', { waitUntil: 'networkidle' });
    const first = await p.evaluate(() => document.querySelector('[data-test=app-iphone], [data-test=app-android]')?.getAttribute('data-test'));
    ok('Android /app: Android section first', first === 'app-android', first);
    await shot(p, '08-android-app-page', true);
    await login(p);
    await p.waitForTimeout(3200);
    ok('Android: no iPhone sheet', !(await p.isVisible('[data-test=ios-install-sheet]')));
    ok('Android: card puts "Download Android app" first', JSON.stringify(await order(p)) === JSON.stringify(['get-app-android', 'get-app-ios']), JSON.stringify(await order(p)));
    const txt = await p.locator('[data-test=get-app-android]').innerText();
    ok('Android: version + size on the button', /v1\.0\.3/.test(txt) && /MB/.test(txt), txt.replace(/\n/g, ' '));
    const href = await p.getAttribute('[data-test=get-app-android]', 'href');
    const apk = await p.request.get(href);
    ok('Android: APK link downloads', apk.ok() && apk.headers()['content-type'] === 'application/vnd.android.package-archive', `${href} ${apk.status()}`);
    await p.locator('[data-test=get-app-card]').scrollIntoViewIfNeeded();
    await shot(p, '09-android-dashboard-card');
    await p.goto(BASE + '/settings/about', { waitUntil: 'networkidle' });
    ok('Settings → About: Get the app', await p.isVisible('[data-test=get-app]'));
    await shot(p, '10-android-settings-about');
    ok('Android: no page errors', errors.length === 0, errors.join(' | '));
    await ctx.close();
}

// 5. Inside the Android app: never the card
{
    const { ctx, p } = await session(cr, { userAgent: UA.androidApp });
    await login(p);
    await p.waitForTimeout(1000);
    ok('Android app (MsgCRMApp UA): no card', !(await p.isVisible('[data-test=get-app-card]')));
    await ctx.close();
}

// 6. Desktop: both buttons + QR; user menu entry; × hides it for good
{
    const ctx = await cr.newContext({ viewport: { width: 1280, height: 860 } });
    const p = await ctx.newPage();
    await login(p);
    ok('Desktop: both buttons + QR', (await order(p)).length === 2 && (await p.isVisible('[data-test=get-app-qr]')));
    await p.locator('[data-test=get-app-card]').scrollIntoViewIfNeeded();
    await shot(p, '11-desktop-dashboard-card');
    await p.locator('[data-test=get-app-card]').evaluate((el) => window.scrollTo(0, 0));
    await p.click('[data-test=user-menu-trigger]');
    const menu = p.locator('[data-test=menu-get-app]');
    await menu.waitFor({ timeout: 3000 }).catch(() => null);
    ok('User menu: Get the app', await menu.isVisible());
    await shot(p, '12-desktop-user-menu');
    await p.keyboard.press('Escape');
    await p.click('[data-test=get-app-card] [data-test=dismiss-banner]');
    await p.waitForTimeout(800);
    await p.reload({ waitUntil: 'networkidle' });
    ok('Dismiss ×: stays hidden after reload', !(await p.isVisible('[data-test=get-app-card]')));
    await ctx.close();
}

await wk.close();
await cr.close();
writeFileSync(`${out}/results.json`, JSON.stringify(results, null, 2));
for (const r of results) console.log(`${r.pass ? 'PASS' : 'FAIL'}  ${r.name}${r.info ? `  (${r.info})` : ''}`);
const failed = results.filter((r) => !r.pass).length;
console.log(`\n${results.length - failed}/${results.length} passed`);
process.exit(failed ? 1 : 0);
