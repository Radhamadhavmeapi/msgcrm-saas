// Phone screenshots (390×844) of the customer panel + checks: no sideways scrolling, tap targets ≥ 44 px (reported),
// no console errors. node tests/e2e/mobile.mjs <outdir>   (dev server; customer login from ~/.secrets-dev)
import { chromium } from 'playwright-core';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';

const BASE = process.env.SMOKE_BASE ?? 'http://127.0.0.1:8098';
const out = process.argv[2] ?? `${homedir()}/reports/mobile`;
const line = readFileSync(`${homedir()}/.secrets-dev`, 'utf8').split('\n').find((l) => l.startsWith('diya.patel@'));
const [email, password] = line.split('=');
mkdirSync(out, { recursive: true });

const b = await chromium.launch({ args: ['--no-sandbox'] });
const ctx = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, userAgent: 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36' });
const p = await ctx.newPage();
const errors = [];
p.on('console', (m) => m.type() === 'error' && !/Failed to load resource|WebSocket|echo|pusher|reverb/i.test(m.text()) && errors.push(m.text().slice(0, 200)));
p.on('pageerror', (e) => errors.push(String(e).slice(0, 200)));

const report = [];
async function check(name) {
    await p.waitForTimeout(700);
    const r = await p.evaluate(() => {
        const wide = document.documentElement.scrollWidth > window.innerWidth + 1;
        const offenders = wide
            ? Array.from(document.querySelectorAll('body *')).filter((el) => el.getBoundingClientRect().right > window.innerWidth + 1 && getComputedStyle(el).position !== 'fixed').slice(0, 5).map((el) => el.tagName.toLowerCase() + '.' + String(el.className).split(' ').slice(0, 3).join('.'))
            : [];
        const small = Array.from(document.querySelectorAll('main a, main button, main [role=button], nav[data-test=mobile-tab-bar] a'))
            .filter((el) => { const b = el.getBoundingClientRect(); return b.width > 0 && b.height > 0 && b.height < 32 && getComputedStyle(el).visibility !== 'hidden'; }).length;
        return { wide, offenders, small, width: document.documentElement.scrollWidth };
    });
    await p.screenshot({ path: `${out}/${name}.png` });
    report.push({ page: name, ...r, errors: errors.splice(0) });
}

await p.goto(BASE + '/login', { waitUntil: 'networkidle' });
await check('01-login');
await p.fill('input[name=email]', email);
await p.fill('input[name=password]', password);
await Promise.all([p.waitForURL((u) => !u.pathname.startsWith('/login')), p.click('button[type=submit]')]);

for (const [name, path] of [['02-dashboard', '/dashboard'], ['03-live-chat-list', '/live-chat'], ['05-contacts', '/contacts'], ['06-campaign-create', '/campaigns/create'], ['07-numbers', '/numbers'], ['08-billing', '/billing'], ['09-settings', '/settings/workspace'], ['10-settings-members', '/settings/members'], ['11-settings-safety', '/settings/safety'], ['12-settings-about', '/settings/about'], ['13-reports', '/reports']]) {
    await p.goto(BASE + path, { waitUntil: 'networkidle' });
    await check(name);
    if (name === '03-live-chat-list') {
        const first = p.locator('[data-test=chat-item]').first();
        if (await first.count()) {
            await first.click();
            await p.waitForTimeout(900);
            await check('04-live-chat-chat');
            const tabBarVisible = await p.locator('[data-test=mobile-tab-bar]').isVisible().catch(() => false);
            report[report.length - 1].tabBarOverChat = tabBarVisible;
        }
    }
    if (name === '07-numbers') {
        const add = p.getByRole('button', { name: /add number|connect/i }).first();
        if (await add.count()) {
            await add.click().catch(() => {});
            await p.waitForTimeout(700);
            await check('07b-numbers-connect');
            const pairing = await p.getByText(/pairing code|phone number/i).first().isVisible().catch(() => false);
            report[report.length - 1].pairingShown = pairing;
            await p.keyboard.press('Escape');
        }
    }
}
await b.close();
writeFileSync(`${out}/report.json`, JSON.stringify(report, null, 2));
for (const r of report) console.log(`${r.wide ? 'WIDE ' : 'ok   '} ${r.page} small<32px:${r.small}${r.offenders.length ? ' ' + r.offenders.join(' ') : ''}${r.errors.length ? ' ERR ' + r.errors.join(' | ') : ''}${r.tabBarOverChat ? ' TABBAR-OVER-CHAT' : ''}${r.pairingShown === false ? ' NO-PAIRING' : ''}`);
