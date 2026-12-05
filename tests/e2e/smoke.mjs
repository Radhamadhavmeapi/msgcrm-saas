#!/usr/bin/env node
// UI smoke test: logs in as customer, reseller and admin, loads EVERY page route and fails on
// console errors, uncaught exceptions, HTTP 5xx or a blank render.
//
//   node tests/e2e/smoke.mjs                       # against the dev server (http://127.0.0.1:8098)
//   SMOKE_BASE=http://127.0.0.1:8098 SMOKE_ROLES=customer,admin node tests/e2e/smoke.mjs
//
// Pages come from two sources so nothing is missed:
//  1. every GET route without parameters (php artisan route:list), filtered to app pages;
//  2. a crawl of same-origin links found on those pages (fills in {id} and {tab} routes), one
//     URL per route pattern (e.g. /campaigns/2 stands for /campaigns/{campaign}).
// Logins come from ~/.secrets-dev (written by `php artisan msgsaas:dev-seed`); never printed.
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { chromium } from 'playwright-core';

const BASE = (process.env.SMOKE_BASE ?? 'http://127.0.0.1:8098').replace(/\/$/, '');
const ROLES = (process.env.SMOKE_ROLES ?? 'customer,reseller,admin').split(',');
const ROOT = join(import.meta.dirname, '..', '..');
const MAX_PAGES = Number(process.env.SMOKE_MAX_PAGES ?? 250);

// Not pages: files, JSON endpoints, auth flows, third-party UIs, public visitor endpoints.
const SKIP = [
    /\/(export|file|proof|sample|errors|picker|messages|pdf|quotation|panel)(\/|$|\?)/, /^\/live-chat\/contact\//, /^\/messaging\//,
    /\/invoices\/[^/]+$/, /^\/quick-send\/contacts/, /^\/admin\/horizon/, /^\/(api|hooks|internal|broadcasting|storage|user|email|up|c|w|f|invitations|reset-password|two-factor-challenge|login|register|forgot-password)(\/|$)/,
    /logout|impersonat/, /\.(csv|pdf|png|svg|js|json|xlsx)$/, /export-all|\/transcript(\/|$|\?)|^\/exports\/\d+\/download/,
];
const skip = (path) => SKIP.some((re) => re.test(path));

function logins() {
    const file = process.env.SMOKE_SECRETS ?? join(homedir(), '.secrets-dev');
    const by = {};
    for (const line of readFileSync(file, 'utf8').split('\n')) {
        const m = line.match(/^([^#=\s]+@[^=\s]+)=(.+)$/);
        if (!m) continue;
        const role = m[1].startsWith('admin@') ? 'admin' : m[1].startsWith('reseller@') ? 'reseller' : m[1].startsWith('diya.patel@') ? 'customer' : null;
        if (role) by[role] = { email: m[1], password: m[2] };
    }
    return by;
}

function routePaths() {
    const php = process.env.PHP_BIN ?? 'php';
    const routes = JSON.parse(execFileSync(php, ['artisan', 'route:list', '--method=GET', '--json'], { cwd: ROOT, encoding: 'utf8' }));
    return routes
        .filter((r) => !r.domain && r.middleware.includes('web') && r.middleware.some((m) => /^auth/.test(m)))
        .map((r) => ({ uri: '/' + r.uri.replace(/^\//, ''), pattern: patternOf('/' + r.uri) }));
}

// "/campaigns/{campaign}" and "/campaigns/12" -> "/campaigns/#"
function patternOf(path) {
    return path.replace(/\{[^}]+\?\}/g, '').replace(/\{[^}]+\}|(?<=\/)\d+(?=\/|$)/g, '#').replace(/\/$/, '') || '/';
}

const SCOPE = { customer: (p) => !/^\/(admin|reseller)(\/|$)/.test(p), reseller: (p) => /^\/reseller(\/|$)/.test(p) || /^\/(settings|help|notifications)/.test(p), admin: (p) => /^\/admin(\/|$)/.test(p) };

const browser = await chromium.launch({ args: ['--no-sandbox'] });
const creds = logins();
const routes = routePaths();
const failures = [];
let visited = 0;

for (const role of ROLES) {
    const login = creds[role];
    if (!login) {
        failures.push({ role, path: '(login)', problems: [`no ${role} login in ~/.secrets-dev`] });
        continue;
    }
    for (const theme of ['light', 'dark'].slice(0, process.env.SMOKE_THEMES === 'both' ? 2 : 1)) {
        const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 }, colorScheme: theme });
        await ctx.addInitScript((t) => localStorage.setItem('appearance', t), theme);
        const page = await ctx.newPage();
        let problems = [];
        page.on('console', (m) => m.type() === 'error' && !/Failed to load resource: the server responded with a status of (403|404)/.test(m.text()) && !/WebSocket|ws:\/\/|Echo|pusher/i.test(m.text()) && problems.push(`console: ${m.text().slice(0, 300)}`));
        page.on('pageerror', (e) => problems.push(`exception: ${e.message.slice(0, 300)}`));

        await page.goto(`${BASE}/login`);
        await page.fill('input[name=email]', login.email);
        await page.fill('input[name=password]', login.password);
        await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15000 }), page.click('button[type=submit]')]);
        problems = [];

        const queue = routes.filter((r) => !r.uri.includes('{') || /\{[^}]+\?\}$/.test(r.uri)).map((r) => r.uri.replace(/\/\{[^}]+\?\}$/, '')).filter((p) => SCOPE[role](p) && !skip(p));
        // Public docs (no auth middleware, so not in the route list): checked once, with the customer.
        if (role === 'customer') queue.push('/docs', '/docs/api', '/docs/channels', '/templates/gallery?tab=flows');
        const seen = new Set();
        const done = new Set(queue.map(patternOf));
        const wanted = new Set(routes.filter((r) => SCOPE[role](r.uri) && !skip(r.uri.replace(/\{[^}]+\}/g, '1'))).map((r) => r.pattern));

        while (queue.length && seen.size < MAX_PAGES) {
            const path = queue.shift();
            if (seen.has(path)) continue;
            seen.add(path);
            problems = [];
            let status = 0;
            try {
                const res = await page.goto(BASE + path, { waitUntil: 'networkidle', timeout: 20000 });
                status = res?.status() ?? 0;
                const type = res?.headers()['content-type'] ?? '';
                if (!type.includes('text/html')) continue;
            } catch (e) {
                if (/Download is starting|net::ERR_ABORTED/.test(String(e))) continue;
                problems.push(`navigation: ${String(e).split('\n')[0]}`);
            }
            visited++;
            if (status >= 500) problems.push(`HTTP ${status}`);
            if ((status === 403 || status === 404) && !(await page.locator('text=is not in your plan').count())) continue; // not allowed for this role
            if (status === 403) problems.push('plan-locked page (the seeded plan lacks a feature this page needs)');
            const text = await page.evaluate(() => (document.querySelector('main') ?? document.querySelector('#app') ?? document.body)?.innerText.trim() ?? '').catch(() => '');
            if (text.length < 20) problems.push(`blank render (${text.length} chars of text)`);
            if (problems.length) failures.push({ role, theme, path, problems: [...new Set(problems)] });

            // Live Chat: conversations are buttons, not links. Open the first one so the chat + CRM panel render too.
            if (path === '/live-chat' && !seen.has('/live-chat#open')) {
                seen.add('/live-chat#open');
                const first = page.locator('[role=listbox] [role=option] button').first();
                if (await first.count()) {
                    problems = [];
                    await first.click();
                    await page.waitForLoadState('networkidle').catch(() => undefined);
                    // Wait for the chat pane (the partial reload can take ~0.5 s); a fixed 500 ms wait was flaky.
                    await page.waitForFunction(() => (document.querySelector('[aria-label="Chat"], [aria-label="चैट"]')?.textContent?.trim().length ?? 0) >= 5, null, { timeout: 10000 }).catch(() => undefined);
                    const chatText = await page.evaluate(() => document.querySelector('[aria-label="Chat"], [aria-label="चैट"]')?.textContent?.trim().length ?? 0).catch(() => 0);
                    if (chatText < 5) problems.push('chat did not open (blank)');
                    if (problems.length) failures.push({ role, theme, path: '/live-chat (open first chat)', problems: [...new Set(problems)] });
                    visited++;
                }
            }

            // Crawl: one URL per unseen route pattern (fills in ids and tabs).
            const links = await page.$$eval('a[href]', (as) => as.map((a) => a.getAttribute('href'))).catch(() => []);
            for (const href of links) {
                let u;
                try {
                    u = new URL(href, BASE + path);
                } catch {
                    continue;
                }
                if (u.origin !== BASE || skip(u.pathname) || !SCOPE[role](u.pathname)) continue;
                const pat = patternOf(u.pathname);
                if (done.has(pat)) continue;
                done.add(pat);
                queue.push(u.pathname);
            }
        }
        // Admin alerts: the page loads and the Senders card saves (same values; no test send).
        if (role === 'admin' && theme === 'light') {
            problems = [];
            try {
                await page.goto(BASE + '/admin/admin-alerts', { waitUntil: 'networkidle', timeout: 20000 });
                await page.locator('[data-test=admin-alerts-page]').waitFor({ timeout: 10000 });
                const [res] = await Promise.all([
                    page.waitForResponse((r) => r.url().endsWith('/admin/admin-alerts/senders') && r.request().method() === 'PUT', { timeout: 15000 }),
                    page.click('[data-test=admin-alerts-save]'),
                ]);
                await page.waitForLoadState('networkidle').catch(() => undefined);
                if (res.status() >= 400) problems.push(`save returned HTTP ${res.status()}`);
                if (await page.locator('[data-test=admin-alerts-page] .text-destructive, [data-test=admin-alerts-page] [role=alert].text-destructive').count()) problems.push('validation error after save');
            } catch (e) {
                problems.push(`admin alerts save: ${String(e).split('\n')[0]}`);
            }
            visited++;
            if (problems.length) failures.push({ role, theme, path: '/admin/admin-alerts (save)', problems: [...new Set(problems)] });
        }
        // Follow-ups: every tab renders; the Follow up dialog and the "Send to all" confirm open and close. Never sends.
        if (role === 'admin' && theme === 'light') {
            for (const tab of ['people', 'templates', 'automation', 'tracker', 'settings']) {
                problems = [];
                try {
                    await page.goto(`${BASE}/admin/followups?tab=${tab}`, { waitUntil: 'networkidle', timeout: 20000 });
                    await page.locator('[data-test=followups-page]').waitFor({ timeout: 10000 });
                    await page.locator(`[data-test=followups-tab-${tab}][data-active=true]`).waitFor({ timeout: 5000 });
                    if (tab === 'people') {
                        const btn = page.locator('[data-test=followups-row] [data-test=followups-followup-btn]:not([disabled])').first();
                        if (await btn.count()) {
                            await btn.click();
                            await page.locator('[data-test=followups-dialog]').waitFor({ timeout: 5000 });
                            await page.waitForLoadState('networkidle').catch(() => undefined); // template preview (read-only POST …/preview)
                            await page.click('[data-test=followups-dialog-cancel]');
                            await page.locator('[data-test=followups-dialog]').waitFor({ state: 'detached', timeout: 5000 });
                        }
                        const bulk = page.locator('[data-test=followups-bulk-btn]');
                        if (await bulk.isEnabled()) {
                            await bulk.click();
                            await page.locator('[data-test=followups-bulk-dialog]').waitFor({ timeout: 5000 });
                            await page.click('[data-test=followups-bulk-cancel]');
                            await page.locator('[data-test=followups-bulk-dialog]').waitFor({ state: 'detached', timeout: 5000 });
                        }
                    }
                } catch (e) {
                    problems.push(`follow-ups: ${String(e).split('\n')[0]}`);
                }
                visited++;
                if (problems.length) failures.push({ role, theme, path: `/admin/followups?tab=${tab}`, problems: [...new Set(problems)] });
            }
        }
        const missed = [...wanted].filter((p) => ![...seen].some((s) => new RegExp('^' + p.replace(/#/g, '[^/]+') + '$').test(s.replace(/\/$/, ''))));
        console.log(`${role}/${theme}: ${seen.size} pages` + (missed.length ? ` (no link found for: ${missed.join(', ')})` : ''));
        await ctx.close();
    }
}

await browser.close();
for (const f of failures) console.log(`FAIL [${f.role}${f.theme ? '/' + f.theme : ''}] ${f.path}\n    ${f.problems.join('\n    ')}`);
console.log(failures.length ? `\nSmoke: ${failures.length} failing page(s) of ${visited}` : `\nSmoke: all ${visited} pages OK`);
process.exit(failures.length ? 1 : 0);
