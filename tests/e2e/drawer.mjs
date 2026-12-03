#!/usr/bin/env node
// Contact drawer checks (run by scripts/predeploy-check.sh after the layout checks).
//
//   node tests/e2e/drawer.mjs          # DEV app (DRAWER_BASE, default http://127.0.0.1:8098), ~/.secrets-dev logins
//
// As the demo customer: on Contacts → Contact stages a card click opens the drawer and sets ?contact=, Esc closes it
// and drops the parameter, browser Back closes it and stays on the board, a ?contact= URL opens it on load, the
// contacts list opens it too, and a stage change made in the drawer moves the card on the board without a page
// navigation. The stage is put back at the end.
import { readFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { chromium } from 'playwright-core';

const BASE = (process.env.DRAWER_BASE ?? process.env.LAYOUT_BASE ?? 'http://127.0.0.1:8098').replace(/\/$/, '');
const line = readFileSync(process.env.LAYOUT_SECRETS ?? join(homedir(), '.secrets-dev'), 'utf8').split('\n').find((l) => l.startsWith('diya.patel@'));
if (!line) {
    console.error('No demo login (diya.patel@…) in ~/.secrets-dev');
    process.exit(1);
}
const [email, password] = line.split('=');
const browser = await chromium.launch({ args: ['--no-sandbox'] });
const failures = [];
const passed = [];
const check = (ok, what) => (ok ? passed.push(what) : failures.push(what));
const T = 10000;

const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, colorScheme: 'light' });
const page = await ctx.newPage();
const errors = [];
page.on('pageerror', (e) => errors.push(e.message));

const drawer = page.locator('[data-test="contact-drawer"]');
const param = (name) => new URL(page.url()).searchParams.get(name);
const loaded = () => drawer.locator('[data-test="contact-drawer-body"][aria-busy="false"] [role="tablist"]').waitFor({ timeout: T });
// Inertia marks full page loads; a drawer must never cause one.
const markPage = () => page.evaluate(() => (window.__drawerMark = Math.random()));
const samePage = async (mark) => (await page.evaluate(() => window.__drawerMark)) === mark;

try {
    await page.goto(`${BASE}/login`);
    await page.fill('#email', email);
    await page.fill('#password', password);
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 }), page.click('[data-test="login-button"]')]);

    // 1. Contact stages board: click a card → drawer + ?contact=.
    await page.goto(`${BASE}/contacts/pipeline`, { waitUntil: 'networkidle' });
    const mark = await markPage();
    const card = page.locator('[data-test="stage-card"]').first();
    await card.waitFor({ timeout: T });
    const id = await card.getAttribute('data-contact');
    await card.click();
    await drawer.waitFor({ state: 'visible', timeout: T });
    await loaded();
    check(param('contact') === id, `board: card click opens the drawer with ?contact=${id} (url ${page.url()})`);

    // 2. Esc closes and drops the parameter.
    await page.keyboard.press('Escape');
    await drawer.waitFor({ state: 'hidden', timeout: T });
    await page.waitForFunction(() => !new URLSearchParams(location.search).has('contact'), null, { timeout: T });
    check(new URL(page.url()).pathname === '/contacts/pipeline' && !param('contact'), 'board: Esc closes the drawer and removes ?contact=');

    // 3. Open again, browser Back closes it and stays on the board (no reload).
    await card.click();
    await drawer.waitFor({ state: 'visible', timeout: T });
    await page.goBack();
    await drawer.waitFor({ state: 'hidden', timeout: T });
    check(new URL(page.url()).pathname === '/contacts/pipeline' && !param('contact') && (await samePage(mark)), 'board: browser Back closes the drawer and stays on the board');

    // 4. Ctrl/Cmd-click keeps a real link to the full page.
    const href = await card.getAttribute('href');
    check(href?.startsWith(`/contacts/${id}`), `board: card is a real link to the full page (${href})`);

    // 5. A stage change in the drawer moves the card on the board without navigation.
    const cardAt = async (cid) =>
        page.evaluate((cid) => {
            const el = document.querySelector(`[data-test="stage-card"][data-contact="${cid}"]`);
            return el?.closest('section[role="listitem"]')?.getAttribute('aria-label') ?? null;
        }, cid);
    const before = await cardAt(id);
    await card.click();
    await drawer.waitFor({ state: 'visible', timeout: T });
    await loaded();
    await drawer.locator('[data-test="contact-stage"]').click();
    const options = page.getByRole('option');
    await options.first().waitFor({ timeout: T });
    const names = await options.allInnerTexts();
    const current = (await drawer.locator('[data-test="contact-stage"]').innerText()).trim();
    const target = names.map((n) => n.trim()).find((n) => n && n !== current);
    await page.getByRole('option', { name: target, exact: true }).click();
    await page.waitForFunction(
        ([cid, name]) => {
            const el = document.querySelector(`[data-test="stage-card"][data-contact="${cid}"]`);
            return (el?.closest('section[role="listitem"]')?.getAttribute('aria-label') ?? '').startsWith(name);
        },
        [id, target],
        { timeout: T },
    ).catch(() => undefined);
    const after = await cardAt(id);
    check(after?.startsWith(target) && (await samePage(mark)) && (await drawer.isVisible()) && param('contact') === id, `board: stage change in the drawer moves the card (${before} → ${after}, wanted ${target})`);
    // Put the stage back.
    const original = (before ?? '').replace(/ · \d+$/, '');
    await drawer.locator('[data-test="contact-stage"]').click();
    await page.getByRole('option', { name: original, exact: true }).click().catch(() => undefined);
    await page.waitForFunction(([cid, name]) => (document.querySelector(`[data-test="stage-card"][data-contact="${cid}"]`)?.closest('section[role="listitem"]')?.getAttribute('aria-label') ?? '').startsWith(name), [id, original], { timeout: T }).catch(() => failures.push(`board: could not put contact ${id} back in "${original}"`));

    // 6. ↓ moves to the next card in the column without closing.
    const column = await page.evaluate((cid) => [...(document.querySelector(`[data-test="stage-card"][data-contact="${cid}"]`)?.closest('section[role="listitem"]')?.querySelectorAll('[data-test="stage-card"]') ?? [])].map((a) => a.getAttribute('data-contact')), id);
    if (column.length > 1) {
        const at = column.indexOf(id);
        const want = column[at + 1] ?? column[at - 1];
        await drawer.locator('[data-test="contact-stage"]').focus(); // a closed drop-down has focus: arrows still move cards
        await page.keyboard.press(column[at + 1] ? 'ArrowDown' : 'ArrowUp');
        check((await page.getByRole('listbox').count()) === 0, 'board: arrow key on a closed drop-down does not open it');
        await page.waitForFunction((w) => new URLSearchParams(location.search).get('contact') === w, want, { timeout: T }).catch(() => undefined);
        check(param('contact') === want && (await drawer.isVisible()), `board: arrow key moves to the neighbouring card (${id} → ${param('contact')}, wanted ${want})`);
    }
    await page.keyboard.press('Escape');
    await drawer.waitFor({ state: 'hidden', timeout: T });

    // 7. Loading a URL with ?contact= opens the drawer.
    await page.goto(`${BASE}/contacts/pipeline?contact=${id}`, { waitUntil: 'networkidle' });
    await drawer.waitFor({ state: 'visible', timeout: T });
    await loaded();
    check(true, 'board: ?contact= in the URL opens the drawer on load');
    await page.keyboard.press('Escape');
    await drawer.waitFor({ state: 'hidden', timeout: T });
    check(!param('contact'), 'board: closing a drawer opened from the URL removes ?contact=');

    // 8. Contacts list: the name link opens the drawer.
    await page.goto(`${BASE}/contacts`, { waitUntil: 'networkidle' });
    const listMark = await markPage();
    const row = page.locator('[data-test="contact-row-link"]').first();
    const rowId = await row.getAttribute('data-contact');
    await row.click();
    await drawer.waitFor({ state: 'visible', timeout: T });
    await loaded();
    check(param('contact') === rowId && new URL(page.url()).pathname === '/contacts', `list: name click opens the drawer with ?contact=${rowId}`);
    await page.goBack();
    await drawer.waitFor({ state: 'hidden', timeout: T });
    check(new URL(page.url()).pathname === '/contacts' && (await samePage(listMark)), 'list: browser Back closes the drawer and stays on the list');

    // 9. Deals board: a deal card opens its contact with ?deal=.
    await page.goto(`${BASE}/pipeline`, { waitUntil: 'networkidle' });
    const deal = page.locator('[data-test="deal-card"] a[href^="/deals/"]').first();
    if (await deal.count()) {
        await deal.click();
        await drawer.waitFor({ state: 'visible', timeout: T });
        await loaded();
        check(!!param('deal') && new URL(page.url()).pathname === '/pipeline' && (await drawer.locator('[data-highlight]').count()) > 0, 'deals board: deal click opens its contact with ?deal= and the deal highlighted');
        await drawer.locator('[data-test="drawer-close"]').click();
        await drawer.waitFor({ state: 'hidden', timeout: T });
        check(!param('deal'), 'deals board: × closes the drawer');
    }
} catch (e) {
    failures.push(`unexpected: ${e.message.split('\n')[0]}`);
}

if (errors.length) failures.push(`page errors: ${errors.slice(0, 3).join(' | ')}`);
await browser.close();
if (failures.length) {
    console.log(`Drawer: ${failures.length} problem(s)\n- ${failures.join('\n- ')}`);
    process.exit(1);
}
console.log(`Drawer: ${passed.length} checks passed (stage board, contacts list, deals board)`);
