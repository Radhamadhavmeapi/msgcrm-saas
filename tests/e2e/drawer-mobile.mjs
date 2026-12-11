// Mobile side menu (drawer) screenshots + solidity check, light and dark, Android and iPhone sizes.
// node tests/e2e/drawer-mobile.mjs <outdir>   (dev server; customer login from ~/.secrets-dev)
// Fails (exit 1) when the open drawer or its plan card is see-through, or the page behind is not dimmed.
import { chromium } from 'playwright-core';
import { mkdirSync, readFileSync } from 'node:fs';
import { homedir } from 'node:os';

const BASE = process.env.SMOKE_BASE ?? 'http://127.0.0.1:8098';
const out = process.argv[2] ?? `${homedir()}/reports/drawer`;
// Live smoke: SMOKE_EMAIL / SMOKE_PASSWORD (the demo workspace); dev: the seeded owner.
const [email, password] = process.env.SMOKE_EMAIL
    ? [process.env.SMOKE_EMAIL, process.env.SMOKE_PASSWORD]
    : readFileSync(`${homedir()}/.secrets-dev`, 'utf8').split('\n').find((l) => l.startsWith('diya.patel@')).split('=');
mkdirSync(out, { recursive: true });

const devices = {
    android: { viewport: { width: 412, height: 915 }, userAgent: 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36' },
    iphone: { viewport: { width: 390, height: 844 }, userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1' },
};
const b = await chromium.launch({ args: ['--no-sandbox'] });
const problems = [];
for (const [dev, d] of Object.entries(devices)) {
    for (const theme of ['light', 'dark']) {
        const ctx = await b.newContext({ ...d, deviceScaleFactor: 2, isMobile: true, hasTouch: true, colorScheme: theme });
        await ctx.addInitScript((t) => localStorage.setItem('appearance', t), theme);
        await ctx.addCookies([{ name: 'appearance', value: theme, url: BASE }]);
        const p = await ctx.newPage();
        await p.goto(BASE + '/login', { waitUntil: 'networkidle' });
        await p.fill('input[name=email]', email);
        await p.fill('input[name=password]', password);
        await Promise.all([p.waitForURL((u) => !u.pathname.startsWith('/login')), p.click('button[type=submit]')]);
        await p.goto(BASE + '/dashboard', { waitUntil: 'networkidle' });
        await p.locator('[data-sidebar=trigger]').first().click();
        await p.waitForTimeout(700);
        const r = await p.evaluate(() => {
            // Alpha of a computed colour in any notation (rgb/rgba/oklab/color(), "/ a" or 4th value).
            const alpha = (el) => {
                const c = getComputedStyle(el).backgroundColor;
                if (c === 'transparent') return 0;
                const slash = c.match(/\/\s*([\d.]+)(%?)\s*\)/);
                if (slash) return slash[2] ? Number(slash[1]) / 100 : Number(slash[1]);
                const rgba = c.match(/rgba\(([^)]+)\)/);
                return rgba ? Number(rgba[1].split(',')[3]) : 1;
            };
            const drawer = document.querySelector('[data-mobile=true][data-slot=sidebar]');
            const overlay = document.querySelector('[data-slot=sheet-overlay]');
            const card = drawer?.querySelector('[data-test=usage-card]');
            return { drawer: drawer ? alpha(drawer) : null, overlay: overlay ? alpha(overlay) : null, card: card ? alpha(card) : null, shadow: drawer ? getComputedStyle(drawer).boxShadow !== 'none' : false };
        });
        if (r.drawer !== 1) problems.push(`${dev}/${theme}: drawer background alpha ${r.drawer}`);
        if (r.card !== null && r.card !== 1) problems.push(`${dev}/${theme}: plan card alpha ${r.card}`);
        if (r.overlay === null || r.overlay < 0.4 || r.overlay > 0.6) problems.push(`${dev}/${theme}: overlay alpha ${r.overlay}`);
        if (!r.shadow) problems.push(`${dev}/${theme}: no edge shadow`);
        await p.screenshot({ path: `${out}/drawer-${dev}-${theme}.png` });
        // The plan card sits at the bottom of the drawer: scroll it into view too.
        await p.locator('[data-mobile=true] [data-test=usage-card]').scrollIntoViewIfNeeded().catch(() => {});
        await p.screenshot({ path: `${out}/drawer-${dev}-${theme}-bottom.png` });
        console.log(dev, theme, JSON.stringify(r));
        await ctx.close();
    }
}
await b.close();
if (problems.length) {
    console.log('PROBLEMS:\n' + problems.join('\n'));
    process.exit(1);
}
console.log('drawer OK');
