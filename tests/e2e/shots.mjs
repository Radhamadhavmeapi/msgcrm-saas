// Screenshots of given paths in light + dark: node tests/e2e/shots.mjs <role> <outdir> /path1 /path2 ...
import { chromium } from 'playwright-core';
import { readFileSync, mkdirSync } from 'node:fs';
import { homedir } from 'node:os';
const BASE = process.env.SMOKE_BASE ?? 'http://127.0.0.1:8098';
const [role, out, ...paths] = process.argv.slice(2);
const pick = { admin: 'admin@', reseller: 'reseller@', customer: 'diya.patel@' }[role];
const line = role === 'guest' ? null : readFileSync(`${homedir()}/.secrets-dev`, 'utf8').split('\n').find((l) => l.startsWith(pick));
const [email, password] = line ? line.split('=') : [null, null];
mkdirSync(out, { recursive: true });
const b = await chromium.launch({ args: ['--no-sandbox'] });
for (const theme of ['light', 'dark']) {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 900 }, colorScheme: theme });
    await ctx.addInitScript((t) => localStorage.setItem('appearance', t), theme);
    await ctx.addCookies([{ name: 'appearance', value: theme, url: BASE }]);
    const p = await ctx.newPage();
    if (email) {
        await p.goto(BASE + '/login');
        await p.fill('input[name=email]', email); await p.fill('input[name=password]', password);
        await Promise.all([p.waitForURL((u) => !u.pathname.startsWith('/login')), p.click('button[type=submit]')]);
    }
    for (const path of paths) {
        await p.goto(BASE + path, { waitUntil: 'networkidle' });
        await p.waitForTimeout(600);
        const name = path.replace(/^\//, '').replace(/[/?=&]/g, '_') || 'home';
        await p.screenshot({ path: `${out}/${name}-${theme}.png`, fullPage: process.env.FULL === '1' });
    }
    await ctx.close();
}
await b.close();
