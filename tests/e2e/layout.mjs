#!/usr/bin/env node
// Layout checks that unit tests can't see (run by scripts/predeploy-check.sh after the smoke test).
//
//   node tests/e2e/layout.mjs          # DEV app (LAYOUT_BASE, default http://127.0.0.1:8098), ~/.secrets-dev logins
//
// Live Chat at 1280 and 1440 px, with the app menu open and collapsed: the conversation list header must fit
// inside its 320 px pane, nothing may stick out under the chat pane, and the "Select" button must be the
// element that actually receives a click (it used to be covered by the chat pane).
import { readFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { chromium } from 'playwright-core';

const BASE = (process.env.LAYOUT_BASE ?? 'http://127.0.0.1:8098').replace(/\/$/, '');
const line = readFileSync(process.env.LAYOUT_SECRETS ?? join(homedir(), '.secrets-dev'), 'utf8').split('\n').find((l) => l.startsWith('diya.patel@'));
if (!line) {
    console.error('No demo login (diya.patel@…) in ~/.secrets-dev');
    process.exit(1);
}
const [email, password] = line.split('=');
const host = new URL(BASE).hostname;
const browser = await chromium.launch({ args: ['--no-sandbox'] });
const failures = [];

// Log in once (login attempts are rate limited) and reuse the session for every viewport.
const loginCtx = await browser.newContext();
const loginPage = await loginCtx.newPage();
await loginPage.goto(`${BASE}/login`);
await loginPage.fill('#email', email);
await loginPage.fill('#password', password);
await Promise.all([loginPage.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 }), loginPage.click('[data-test="login-button"]')]);
const session = await loginCtx.storageState();
await loginCtx.close();

for (const width of [1280, 1440]) {
    for (const sidebar of ['open', 'collapsed']) {
        const ctx = await browser.newContext({ viewport: { width, height: 900 }, colorScheme: 'light', storageState: session });
        await ctx.addCookies([{ name: 'sidebar_state', value: sidebar === 'open' ? 'true' : 'false', domain: host, path: '/' }]);
        const page = await ctx.newPage();
        await page.goto(`${BASE}/live-chat`, { waitUntil: 'networkidle' });
        await page.waitForTimeout(500);

        const r = await page.evaluate(() => {
            const pane = document.querySelector('[data-test="inbox-list"]');
            const header = document.querySelector('[data-test="inbox-list-header"]');
            const select = document.querySelector('[data-test="inbox-select"]');
            if (!pane || !header || !select) return { missing: true };
            const p = pane.getBoundingClientRect();
            const sticking = [...header.querySelectorAll('*')].filter((el) => {
                const b = el.getBoundingClientRect();
                return b.width > 0 && b.right > p.right + 1 && getComputedStyle(el).position !== 'fixed';
            }).map((el) => el.getAttribute('aria-label') || el.textContent?.trim().slice(0, 30) || el.tagName);
            const s = select.getBoundingClientRect();
            const hit = document.elementFromPoint(s.left + s.width / 2, s.top + s.height / 2);
            return { headerScroll: header.scrollWidth, headerClient: header.clientWidth, sticking: sticking.slice(0, 5), selectClickable: !!hit && (hit === select || select.contains(hit)) };
        });
        const where = `Live Chat ${width}px, menu ${sidebar}`;
        if (r.missing) failures.push(`${where}: list pane / header / Select button not found`);
        else {
            if (r.headerScroll > r.headerClient + 1) failures.push(`${where}: list header is ${r.headerScroll}px wide inside ${r.headerClient}px`);
            if (r.sticking.length) failures.push(`${where}: sticks out of the list pane: ${r.sticking.join(', ')}`);
            if (!r.selectClickable) failures.push(`${where}: the Select button is covered`);
        }
        await ctx.close();
    }
}

await browser.close();
if (failures.length) {
    console.log(`Layout: ${failures.length} problem(s)\n- ${failures.join('\n- ')}`);
    process.exit(1);
}
console.log('Layout: Live Chat list fits at 1280/1440 px with the menu open and collapsed');
