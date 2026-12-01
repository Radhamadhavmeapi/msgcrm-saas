#!/usr/bin/env node
// UI screenshots -> docs/screenshots/*.jpg (Playwright, bundled Chromium).
//
//   npx playwright-core install chromium-headless-shell     # once
//   node scripts/screenshots.mjs                             # uses demo logins from ~/.secrets
//
// Env: SHOT_BASE (default https://login.msgcrm.in), SHOT_RESOLVE_LOCAL=1 maps the host to 127.0.0.1,
//      SHOT_SECRETS (default ~/.secrets), SHOT_ADMIN_EMAIL / SHOT_ADMIN_PASSWORD for admin pages.
// Passwords are read from the secrets file and never printed.
import { readFileSync, mkdirSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { chromium } from 'playwright-core';

const BASE = process.env.SHOT_BASE ?? 'https://login.msgcrm.in';
const OUT = join(import.meta.dirname, '..', 'docs', 'screenshots');
const host = new URL(BASE).hostname;
mkdirSync(OUT, { recursive: true });

function logins() {
    const file = process.env.SHOT_SECRETS ?? join(homedir(), '.secrets');
    const out = {};
    for (const line of readFileSync(file, 'utf8').split('\n')) {
        const m = line.match(/^(\w+?)_(email|password)=(.*)$/);
        if (m) (out[m[1]] ??= {})[m[2]] = m[3]; // later blocks win
    }
    if (process.env.SHOT_ADMIN_EMAIL) out.super_admin = { email: process.env.SHOT_ADMIN_EMAIL, password: process.env.SHOT_ADMIN_PASSWORD };
    // Dev environment: ~/.secrets-dev holds "email=password" lines from msgsaas:dev-seed.
    if (process.env.SHOT_DEV) {
        for (const line of readFileSync(join(homedir(), '.secrets-dev'), 'utf8').split('\n')) {
            const m = line.match(/^([^#=\s]+@[^=\s]+)=(.+)$/);
            if (!m) continue;
            const role = m[1].startsWith('admin@') ? 'super_admin' : m[1].startsWith('reseller@') ? 'reseller' : m[1].startsWith('diya.patel@') ? 'demo_workspace' : null;
            if (role) out[role] = { email: m[1], password: m[2] };
        }
    }
    return out;
}

const browser = await chromium.launch({
    args: ['--no-sandbox', ...(process.env.SHOT_RESOLVE_LOCAL ? [`--host-resolver-rules=MAP ${host} 127.0.0.1`] : [])],
});

const DESKTOP = { width: 1440, height: 900 };
const MOBILE = { width: 390, height: 844 };

const THEME = process.env.SHOT_THEME;

async function context({ theme = THEME ?? 'dark', viewport = DESKTOP, mobile = false } = {}) {
    const ctx = await browser.newContext({
        viewport,
        deviceScaleFactor: mobile ? 2 : 1,
        isMobile: mobile,
        hasTouch: mobile,
        colorScheme: theme,
        reducedMotion: 'no-preference',
    });
    await ctx.addCookies([{ name: 'appearance', value: theme, domain: host, path: '/' }]);
    await ctx.addInitScript((t) => localStorage.setItem('appearance', t), theme);
    return ctx;
}

async function login(page, creds) {
    await page.goto(`${BASE}/login`);
    await page.fill('#email', creds.email);
    await page.fill('#password', creds.password);
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 }), page.click('[data-test="login-button"]')]);
}

async function setLocale(page, locale) {
    const xsrf = decodeURIComponent((await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '');
    await page.request.post(`${BASE}/locale`, { form: { locale }, headers: { 'X-XSRF-TOKEN': xsrf, Referer: `${BASE}/dashboard` } });
}

async function shot(page, name, path, { before, fullPage = false } = {}) {
    if (path) await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle' });
    await page.waitForTimeout(1400); // let entry animations and count-ups finish
    if (before) await before(page);
    const file = THEME && !name.endsWith('-dark') && !name.endsWith('-light') ? `${name}-${THEME}` : name;
    await page.screenshot({ path: join(OUT, `${file}.jpg`), type: 'jpeg', quality: 82, fullPage });
    console.log('saved', name);
}

const accounts = logins();
const done = [];

// ---- Guest pages
if (!process.env.SHOT_ADMIN_ONLY) {
    const ctx = await context();
    const page = await ctx.newPage();
    await shot(page, '01-login-dark', '/login');
    await shot(page, '02-register-dark', '/register');
    await ctx.close();

    if (!THEME) {
        const light = await context({ theme: 'light' });
        await shot(await light.newPage(), '03-login-light', '/login');
        await light.close();
    }

    const mobile = await context({ viewport: MOBILE, mobile: true });
    await shot(await mobile.newPage(), '04-login-mobile', '/login');
    await mobile.close();
    done.push('guest');
}

// ---- Customer (demo workspace)
if (accounts.demo_workspace && !process.env.SHOT_ADMIN_ONLY) {
    const ctx = await context();
    const page = await ctx.newPage();
    await login(page, accounts.demo_workspace);
    await shot(page, '10-dashboard-dark', '/dashboard', { fullPage: true });
    await shot(page, '11-command-palette', '/dashboard', { before: async (p) => { await p.keyboard.press('Control+k'); await p.waitForTimeout(400); } });
    await shot(page, '12-notifications-drawer', '/dashboard', { before: async (p) => { await p.click('[data-test="notifications-trigger"]'); await p.waitForTimeout(600); } });
    await shot(page, '13-numbers', '/numbers', { fullPage: true });
    await shot(page, '13b-connect-dialog-qr', '/numbers?connect=1');
    await shot(page, '13c-connect-dialog-pairing', '/numbers?connect=1', { before: async (p) => { await p.getByRole('tab').nth(1).click(); await p.waitForTimeout(300); } });
    await shot(page, '14-automation', '/automation');
    await shot(page, '14b-automation-replies', '/automation/replies', { fullPage: true });
    await shot(page, '14c-automation-scheduled', '/automation/scheduled');
    await shot(page, '60-contacts', '/contacts', { fullPage: true });
    await shot(page, '61-contacts-filters', '/contacts?filters=1&status=subscribed');
    await shot(page, '62-contacts-pipeline', '/contacts/pipeline');
    const firstContact = await page.evaluate(() => document.querySelector('a[href^="/contacts/"][href$="1"], table a[href^="/contacts/"]')?.getAttribute('href'));
    if (firstContact) await shot(page, '63-contact-profile', firstContact, { fullPage: true });
    await shot(page, '64-contacts-segments', '/contacts/segments');
    await shot(page, '65-contacts-import', '/contacts/import');
    await shot(page, '66-contacts-fields', '/contacts/settings/fields');
    await shot(page, '67-contacts-stages', '/contacts/settings/stages');
    await shot(page, '68-contacts-duplicates', '/contacts/duplicates');
    await shot(page, '70-templates', '/templates', { fullPage: true });
    const firstTpl = await page.evaluate(() => document.querySelector('a[href$="/edit"]')?.getAttribute('href'));
    if (firstTpl) await shot(page, '71-template-builder', firstTpl, { fullPage: true });
    await shot(page, '72-template-new-poll', '/templates/create?type=poll', { fullPage: true });
    await shot(page, '73-media-library', '/media');
    await shot(page, '80-quick-send', '/quick-send', { fullPage: true });
    await shot(page, '81-campaigns', '/campaigns');
    const firstCampaign = await page.evaluate(() => document.querySelector('a[href^="/campaigns/"]:not([href$="create"])')?.getAttribute('href'));
    if (firstCampaign) await shot(page, '82-campaign-detail', firstCampaign, { fullPage: true });
    await shot(page, '83-campaign-wizard', '/campaigns/create');
    await shot(page, '84-live-chat', '/live-chat', { before: async (p) => { await p.locator('[role="option"] button').first().click(); await p.waitForTimeout(1200); } });
    await shot(page, '85-live-chat-team', '/live-chat/stats');
    await shot(page, '86-flows', '/flows');
    const firstFlow = await page.evaluate(() => document.querySelector('a[href^="/flows/"]')?.getAttribute('href'));
    if (firstFlow) {
        await shot(page, '87-flow-builder', firstFlow, { before: async (p) => { await p.locator('.react-flow__node-menu').first().click(); await p.waitForTimeout(500); } });
        await shot(page, '88-flow-test-mode', firstFlow, { before: async (p) => { await p.getByRole('button', { name: /^Test$/ }).click(); await p.getByRole('button', { name: /Start test/ }).click(); await p.waitForTimeout(900); } });
    }
    await shot(page, '15-settings-members', '/settings/members');
    await setLocale(page, 'hi');
    await shot(page, '16-dashboard-hindi', '/dashboard');
    await setLocale(page, 'en');
    await ctx.close();

    if (!THEME) {
        const light = await context({ theme: 'light' });
        const lp = await light.newPage();
        await login(lp, accounts.demo_workspace);
        await shot(lp, '17-dashboard-light', '/dashboard', { fullPage: true });
        await light.close();
    }

    const mobile = await context({ viewport: MOBILE, mobile: true });
    const mp = await mobile.newPage();
    await login(mp, accounts.demo_workspace);
    await shot(mp, '18-dashboard-mobile', '/dashboard');
    await shot(mp, '19-sidebar-drawer-mobile', '/dashboard', { before: async (p) => { await p.click('[data-sidebar="trigger"]'); await p.waitForTimeout(500); } });
    await mobile.close();
    done.push('customer');
}

// ---- Reseller
if (accounts.reseller && !process.env.SHOT_ADMIN_ONLY) {
    const ctx = await context();
    const page = await ctx.newPage();
    await login(page, accounts.reseller);
    await shot(page, '20-reseller-overview', '/reseller');
    await shot(page, '21-reseller-customers', '/reseller/customers');
    await shot(page, '22-reseller-branding', '/reseller/branding', { fullPage: true });
    await shot(page, '23-reseller-domains', '/reseller/domains');
    await ctx.close();
    done.push('reseller');
}

// ---- Super admin (only if credentials are given): every admin page, dark and light
if (accounts.super_admin?.password) {
    const pages = [
        ['30-admin-overview', '/admin'],
        ['31-admin-users', '/admin/users'],
        ['32-admin-user-detail', '/admin/users/3'],
        ['33-admin-workspaces', '/admin/workspaces'],
        ['34-admin-resellers', '/admin/resellers'],
        ['35-admin-numbers', '/admin/numbers'],
        ['36-admin-plans', '/admin/plans'],
        ['37-admin-payments', '/admin/payments'],
        ['38-admin-coupons', '/admin/coupons'],
        ['39-admin-invoices', '/admin/invoices'],
        ['40-admin-settings-general', '/admin/settings/general'],
        ['41-admin-settings-email', '/admin/settings/email'],
        ['42-admin-email-templates', '/admin/settings/templates'],
        ['43-admin-settings-registration', '/admin/settings/registration'],
        ['44-admin-settings-whatsapp', '/admin/settings/whatsapp'],
        ['45-admin-settings-payments', '/admin/settings/payments'],
        ['46-admin-settings-ai', '/admin/settings/ai'],
        ['47-admin-settings-storage', '/admin/settings/storage'],
        ['48-admin-settings-security', '/admin/settings/security'],
        ['49-admin-settings-maintenance', '/admin/settings/maintenance'],
        ['50-admin-announcements', '/admin/announcements'],
        ['51-admin-audit-logs', '/admin/audit-logs'],
        ['52-admin-system', '/admin/system'],
    ];
    for (const theme of ['dark', 'light']) {
        const ctx = await context({ theme });
        const page = await ctx.newPage();
        await login(page, accounts.super_admin);
        for (const [name, path] of pages) {
            if (process.env.SHOT_ONLY && !name.startsWith(process.env.SHOT_ONLY)) continue;
            await shot(page, `${name}-${theme}`, path, { fullPage: true });
        }
        await ctx.close();
    }
    done.push('admin');
}

await browser.close();
console.log('done:', done.join(', '));
