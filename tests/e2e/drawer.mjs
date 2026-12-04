#!/usr/bin/env node
// Contact drawer checks (run by scripts/predeploy-check.sh after the layout checks).
//
//   node tests/e2e/drawer.mjs          # DEV app (DRAWER_BASE, default http://127.0.0.1:8098), ~/.secrets-dev logins
//
// As the demo customer: on Contacts → Contact stages a card click opens the drawer and sets ?contact=, Esc closes it
// and drops the parameter, browser Back closes it and stays on the board, a ?contact= URL opens it on load, the
// contacts list opens it too, and a stage change made in the drawer moves the card on the board without a page
// navigation. The stage is put back at the end. Then: bulk "Add to pipeline…" on the contacts table, deal badges and the
// duplicate guard, the deal drawer (?deal=, Esc/Back), column totals, and no horizontal scroll in either drawer at
// 1440/1280/1024/768/390 with a long name, note, UTM URL and services (fixture: artisan msgsaas:e2e-fixtures).
import { execFileSync } from 'node:child_process';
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
// Long-text fixture contact (dev only, idempotent; nothing is ever sent to it).
const FIXTURE_PHONE = '919999900001';
const fixture = execFileSync(process.env.PHP_BIN ?? '/www/server/php/83/bin/php', ['artisan', 'msgsaas:e2e-fixtures'], { cwd: new URL('../..', import.meta.url).pathname, encoding: 'utf8' }).trim().split('\n').pop();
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
    await drawer.locator('[data-test="contact-drawer-body"][aria-busy="false"]').waitFor({ timeout: T }).catch(() => undefined);
    await page.waitForTimeout(300); // let the post-change refresh settle before reopening the drop-down
    await drawer.locator('[data-test="contact-stage"]').click();
    await page.getByRole('option', { name: original, exact: true }).waitFor({ timeout: T }).catch(() => undefined);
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

    // 9. Bulk "Add to pipeline…" from the contacts table, on the long-text fixture contact (no messages are sent).
    await page.goto(`${BASE}/contacts?search=${FIXTURE_PHONE}`, { waitUntil: 'networkidle' });
    await page.locator('tbody [role="checkbox"]').first().click();
    await page.locator('[data-test="bulk-add-to-pipeline"]').click();
    const atp = page.locator('[data-test="add-to-pipeline-dialog"]');
    // One person already in the pipeline → the form opens on the duplicate guard instead (re-runs).
    await atp.locator('[data-test="atp-submit"], [data-test="duplicate-guard"]').first().waitFor({ timeout: T });
    if (await atp.locator('[data-test="duplicate-guard"]').count()) passed.push('contacts table: bulk "Add to pipeline…" spots the existing deal');
    else await atp.locator('[data-test="atp-submit"]').click();
    // A new deal, or (on re-runs) the duplicate note: either way the person ends up with an open deal.
    await Promise.race([
        page.locator('[data-sonner-toast]').first().waitFor({ timeout: T }),
        atp.locator('[data-test="bulk-duplicates"]').waitFor({ timeout: T }),
    ]).catch(() => undefined);
    check((await page.locator('[data-sonner-toast]').count()) > 0 || (await atp.locator('[data-test="bulk-duplicates"], [data-test="duplicate-guard"]').count()) > 0, 'contacts table: bulk "Add to pipeline…" creates the deal (or reports the duplicate)');
    await page.keyboard.press('Escape');

    // 10. Contact stages board: deal badges on cards; single "Add to pipeline" shows the duplicate guard.
    await page.goto(`${BASE}/contacts/pipeline?contact=${fixture}`, { waitUntil: 'networkidle' });
    await drawer.waitFor({ state: 'visible', timeout: T });
    await loaded();
    const badge = drawer.locator('[data-test="deal-badge"]').first();
    await badge.waitFor({ timeout: T }).catch(() => undefined);
    const dealId = await badge.getAttribute('data-deal').catch(() => null);
    check(!!dealId, 'contact drawer: header shows the open deal as a badge');
    check((await page.locator('[data-test="deal-badges"]').count()) > 0, 'contact stages board: cards show deal badges');
    await drawer.locator('[data-test="add-to-pipeline"]').first().click();
    await page.locator('[data-test="atp-submit"], [data-test="duplicate-guard"]').first().waitFor({ timeout: T });
    // The default pipeline is the last one used, which already holds the deal, so the guard shows (now or on submit).
    if (!(await page.locator('[data-test="duplicate-guard"]').count())) await page.locator('[data-test="atp-submit"]').click();
    const guard = page.locator('[data-test="duplicate-guard"]');
    await guard.waitFor({ timeout: T }).catch(() => undefined);
    check((await guard.count()) > 0 && (await page.locator('[data-test="duplicate-anyway"]').count()) > 0, 'add to pipeline: duplicate guard offers "Open it" and "Create anyway"');
    // "Open it" switches the drawer to the deal, without a page change.
    const boardMark = await markPage();
    await page.locator('[data-test="duplicate-open"]').click().catch(() => undefined);
    await page.waitForFunction(() => new URLSearchParams(location.search).has('deal'), null, { timeout: T }).catch(() => undefined);
    await drawer.locator('[data-test="deal-profile"]').waitFor({ timeout: T }).catch(() => undefined);
    check(!!param('deal') && (await drawer.locator('[data-test="deal-profile"]').count()) > 0 && (await samePage(boardMark)), 'duplicate guard: "Open it" opens the deal drawer in place');
    await page.keyboard.press('Escape');
    await drawer.waitFor({ state: 'hidden', timeout: T }).catch(() => undefined);

    // 11. No horizontal scroll in either drawer, at every width, with the long name / note / UTM / services.
    const overflow = () =>
        page.evaluate(() => {
            const body = document.querySelector('[data-test="contact-drawer-body"]');
            const doc = document.documentElement;
            const wide = body ? [...body.querySelectorAll('*')].filter((el) => el.getBoundingClientRect().right > body.getBoundingClientRect().right + 1 && getComputedStyle(el).position !== 'fixed' && !el.closest('[data-slot="tabs-strip"], .overflow-x-auto')) : [];
            return { body: body ? body.scrollWidth - body.clientWidth : 0, page: doc.scrollWidth - doc.clientWidth, culprit: wide[0] ? `${wide[0].tagName}.${String(wide[0].className).slice(0, 60)}` : null };
        });
    for (const width of [1440, 1280, 1024, 768, 390]) {
        await page.setViewportSize({ width, height: width < 600 ? 844 : 900 });
        await page.goto(`${BASE}/contacts/pipeline?contact=${fixture}`, { waitUntil: 'networkidle' });
        await drawer.waitFor({ state: 'visible', timeout: T });
        await loaded();
        const bad = [];
        for (const tab of ['timeline', 'notes', 'fields', 'messages', 'deals', 'activity']) {
            const trigger = drawer.locator(`[role="tab"][id$="-trigger-${tab}"]`);
            if (!(await trigger.count())) continue;
            await trigger.click();
            // The active tab must be scrolled into view in its strip.
            const vis = await trigger.evaluate((el) => { const s = el.closest('[data-slot="tabs-strip"]'); if (!s) return true; const a = el.getBoundingClientRect(); const b = s.getBoundingClientRect(); return a.left >= b.left - 1 && a.right <= b.right + 1; });
            if (!vis) bad.push(`${tab}: active tab hidden in the strip`);
            if (tab === 'fields') await drawer.locator('[data-test="lead-tracking-toggle"]').click().catch(() => bad.push('fields: no lead details card'));
            const o = await overflow();
            if (o.body > 1 || o.page > 1) bad.push(`${tab}: +${o.body}px body, +${o.page}px page (${o.culprit})`);
        }
        check(bad.length === 0, `contact drawer @${width}: no horizontal scroll ${bad.length ? `(${bad.join('; ')})` : ''}`);
        if (dealId) {
            await page.goto(`${BASE}/pipeline?deal=${dealId}`, { waitUntil: 'networkidle' });
            await drawer.locator('[data-test="deal-profile"]').waitFor({ timeout: T });
            const dbad = [];
            for (const tab of ['chat', 'details', 'notes', 'timeline', 'audit']) {
                const trigger = drawer.locator(`[role="tab"][id$="-trigger-${tab}"]`);
                if (!(await trigger.count())) continue;
                await trigger.click();
                const o = await overflow();
                if (o.body > 1 || o.page > 1) dbad.push(`${tab}: +${o.body}px body, +${o.page}px page (${o.culprit})`);
            }
            check(dbad.length === 0, `deal drawer @${width}: no horizontal scroll ${dbad.length ? `(${dbad.join('; ')})` : ''}`);
            if (width < 600) {
                const box = await drawer.boundingBox();
                check(box && box.width >= width - 1, `deal drawer @${width}: opens as a full-screen sheet`);
            }
        }
    }
    await page.setViewportSize({ width: 1440, height: 900 });

    // 12. Deals board: column count + ₹ total; a card click opens the deal drawer (?deal=), chat tab first; Esc / Back close it.
    await page.goto(`${BASE}/pipeline`, { waitUntil: 'networkidle' });
    const dealsMark = await markPage();
    check((await page.locator('[data-test="column-total"]').count()) > 0 && (await page.locator('[data-test="column-count"]').count()) > 0, 'deals board: columns show count and ₹ total');
    const dcard = page.locator('[data-test="deal-card"]').first();
    if (await dcard.count()) {
        const did = await dcard.getAttribute('data-deal');
        await dcard.locator('a[href^="/deals/"]').click();
        await drawer.locator('[data-test="deal-profile"]').waitFor({ timeout: T });
        const first = await drawer.locator('[role="tab"][data-state="active"]').first().innerText().catch(() => '');
        check(param('deal') === did && new URL(page.url()).pathname === '/pipeline', `deals board: card click opens the deal drawer with ?deal=${did}`);
        check(/chat|details/i.test(first), `deal drawer: opens on Chat (or Details without a contact), got "${first.trim()}"`);
        await page.keyboard.press('Escape');
        await drawer.waitFor({ state: 'hidden', timeout: T });
        check(!param('deal') && (await samePage(dealsMark)), 'deals board: Esc closes the deal drawer and keeps the board');
        await dcard.locator('a[href^="/deals/"]').click();
        await drawer.locator('[data-test="deal-profile"]').waitFor({ timeout: T });
        await page.goBack();
        await drawer.waitFor({ state: 'hidden', timeout: T });
        check(new URL(page.url()).pathname === '/pipeline' && (await samePage(dealsMark)), 'deals board: Back closes the deal drawer and stays on the board');
    }
} catch (e) {
    const at = (e.stack ?? '').split('\n').find((l) => l.includes('drawer.mjs')) ?? '';
    failures.push(`unexpected: ${e.message.split('\n')[0]} ${at.trim()}`);
    await page.screenshot({ path: '/tmp/drawer-fail.png' }).catch(() => undefined);
}

if (errors.length) failures.push(`page errors: ${errors.slice(0, 3).join(' | ')}`);
await browser.close();
if (failures.length) {
    console.log(`Drawer: ${failures.length} problem(s)\n- ${failures.join('\n- ')}`);
    process.exit(1);
}
console.log(`Drawer: ${passed.length} checks passed (stage board, contacts list, bulk add, duplicate guard, deal drawer, no horizontal scroll at 1440/1280/1024/768/390)`);
