#!/usr/bin/env node
// Live Chat UI checks (run by scripts/predeploy-check.sh): light and dark, at 1440 and 390 px, on a fixture chat that
// holds every kind of message (artisan msgsaas:e2e-livechat; fictional phone, nothing is sent).
//
//   node tests/e2e/livechat.mjs        # DEV app (LIVECHAT_BASE, default http://127.0.0.1:8098), ~/.secrets-dev logins
//   LIVECHAT_SHOTS=/path node tests/e2e/livechat.mjs   # also save screenshots there
//
// Fails when: anything scrolls sideways (page, chat list, chat stream), a message kind does not draw (bubbles, tails,
// buttons / list / CTA / menu reply / text-menu note, pictures grid, document, voice note with speed, 160 px sticker,
// location, contact card, link card, reactions, team-only label, note, date separator, unread divider), the message
// actions menu misses an action, the "View options" list sheet does not open, or on a phone the list and the chat
// are not separate screens.
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { chromium } from 'playwright-core';

const BASE = (process.env.LIVECHAT_BASE ?? 'http://127.0.0.1:8098').replace(/\/$/, '');
const SHOTS = process.env.LIVECHAT_SHOTS ?? null;
const ROOT = new URL('../..', import.meta.url).pathname;
const line = readFileSync(process.env.LIVECHAT_SECRETS ?? join(homedir(), '.secrets-dev'), 'utf8').split('\n').find((l) => l.startsWith('diya.patel@'));
if (!line) {
    console.error('No demo login (diya.patel@…) in ~/.secrets-dev');
    process.exit(1);
}
const [email, password] = line.split('=');
const chat = execFileSync(process.env.PHP_BIN ?? '/www/server/php/83/bin/php', ['artisan', 'msgsaas:e2e-livechat'], { cwd: ROOT, encoding: 'utf8' }).trim().split('\n').pop();
if (!/^\d+$/.test(chat)) {
    console.error('Fixture chat not created:', chat);
    process.exit(1);
}
if (SHOTS) mkdirSync(SHOTS, { recursive: true });

const browser = await chromium.launch({ args: ['--no-sandbox'] });
const failures = [];
const loginCtx = await browser.newContext();
const loginPage = await loginCtx.newPage();
await loginPage.goto(`${BASE}/login`);
await loginPage.fill('#email', email);
await loginPage.fill('#password', password);
await Promise.all([loginPage.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 }), loginPage.click('[data-test="login-button"]')]);
const session = await loginCtx.storageState();
await loginCtx.close();

const MUST = ['bubble-in', 'bubble-out', 'interactive-buttons', 'interactive-list', 'interactive-cta', 'interactive-reply', 'interactive-delivery', 'media-grid', 'document-card', 'voice-note', 'voice-speed', 'sticker', 'location-card', 'contact-card', 'link-preview', 'reactions', 'agent-label', 'note-bubble', 'unread-divider'];

for (const theme of ['light', 'dark']) {
    for (const width of [1440, 390]) {
        const where = `Live Chat ${theme} ${width}px`;
        const ctx = await browser.newContext({ viewport: { width, height: width > 500 ? 900 : 844 }, colorScheme: theme, storageState: session, deviceScaleFactor: 1 });
        await ctx.addInitScript((t) => localStorage.setItem('appearance', t), theme);
        await ctx.addCookies([{ name: 'appearance', value: theme, url: BASE }]);
        const page = await ctx.newPage();
        const errors = [];
        page.on('pageerror', (e) => errors.push(e.message));

        // The list on its own first (a phone shows only the list).
        await page.goto(`${BASE}/live-chat`, { waitUntil: 'networkidle' });
        await page.waitForSelector('[data-test="chat-item"]', { timeout: 15000 });
        if (SHOTS && width > 500) await page.screenshot({ path: join(SHOTS, `livechat-${theme}-${width}-list.png`) });
        if (width < 500) {
            if (SHOTS) await page.screenshot({ path: join(SHOTS, `livechat-${theme}-${width}-list.png`) });
            await page.click(`[data-test="chat-item"] >> nth=0`);
            await page.waitForSelector('[data-test="chat-pane"]');
            if (await page.isVisible('[data-test="inbox-list"]')) failures.push(`${where}: chat list still visible next to the open chat on a phone`);
        }

        // Fresh fixture (2 unread) before opening it: earlier visits marked it read.
        execFileSync(process.env.PHP_BIN ?? '/www/server/php/83/bin/php', ['artisan', 'msgsaas:e2e-livechat'], { cwd: ROOT });
        await page.goto(`${BASE}/live-chat?c=${chat}`, { waitUntil: 'networkidle' });
        await page.waitForSelector('[data-test="chat-stream"] [data-message]', { timeout: 15000 });
        await page.waitForTimeout(600);

        const r = await page.evaluate((must) => {
            const missing = must.filter((k) => !document.querySelector(`[data-test="${k}"]`));
            const doc = document.scrollingElement;
            const stream = document.querySelector('[data-test="chat-stream"]');
            const list = document.querySelector('[data-test="inbox-list"] ul');
            const header = document.querySelector('[data-test="chat-pane"] header');
            const s = stream.getBoundingClientRect();
            const outside = [...stream.querySelectorAll('[data-message] > div')].filter((b) => {
                const r = b.getBoundingClientRect();
                return r.width > 0 && (r.right > s.right + 1 || r.left < s.left - 1);
            }).map((b) => b.closest('[data-message]').getAttribute('data-message'));
            const sticker = document.querySelector('[data-test="sticker"] img');
            const dark = document.documentElement.classList.contains('dark');
            const tails = document.querySelectorAll('[data-test="bubble-out"] > svg, [data-test="bubble-in"] > svg').length;
            const day = [...stream.querySelectorAll('.sticky span')].length;
            return {
                missing,
                pageOverflow: doc.scrollWidth - window.innerWidth,
                streamOverflow: stream.scrollWidth - stream.clientWidth,
                listOverflow: list && list.offsetParent ? list.scrollWidth - list.clientWidth : 0,
                headerOverflow: header.scrollWidth - header.clientWidth,
                outside,
                sticker: sticker ? Math.round(sticker.getBoundingClientRect().width) : 0,
                dark,
                tails,
                day,
            };
        }, MUST);
        if (r.missing.length) failures.push(`${where}: not drawn: ${r.missing.join(', ')}`);
        if (r.pageOverflow > 1) failures.push(`${where}: page scrolls sideways by ${r.pageOverflow}px`);
        if (r.streamOverflow > 1) failures.push(`${where}: chat scrolls sideways by ${r.streamOverflow}px`);
        if (r.listOverflow > 1) failures.push(`${where}: chat list scrolls sideways by ${r.listOverflow}px`);
        if (r.headerOverflow > 1) failures.push(`${where}: chat header is ${r.headerOverflow}px too wide`);
        if (r.outside.length) failures.push(`${where}: messages outside the chat: ${r.outside.slice(0, 5).join(', ')}`);
        if (r.sticker !== 160) failures.push(`${where}: sticker is ${r.sticker}px wide (expected 160)`);
        if (r.dark !== (theme === 'dark')) failures.push(`${where}: wrong theme`);
        if (r.tails < 3) failures.push(`${where}: bubble tails missing (${r.tails})`);
        if (r.day < 1) failures.push(`${where}: no date separator`);

        if (SHOTS) {
            await page.locator('[data-test="interactive-buttons"]').first().evaluate((el) => el.scrollIntoView({ block: 'start' }));
            await page.waitForTimeout(300);
            await page.screenshot({ path: join(SHOTS, `livechat-${theme}-${width}-menus.png`) });
            await page.evaluate(() => { const s = document.querySelector('[data-test="chat-stream"]'); s.scrollTop = s.scrollHeight; });
            await page.waitForTimeout(300);
            await page.screenshot({ path: join(SHOTS, `livechat-${theme}-${width}.png`) });
        }

        // Message actions: all seven, and the list sheet.
        const bubble = page.locator('[data-test="bubble-in"]').first();
        await bubble.scrollIntoViewIfNeeded();
        await bubble.hover();
        await bubble.locator('[data-test="bubble-menu"]').click();
        const items = await page.locator('[role="menuitem"]').allTextContents();
        for (const want of ['Reply', 'Forward', 'Copy', 'Star', 'Message info', 'Delete for me']) {
            if (!items.some((x) => x.includes(want))) failures.push(`${where}: message menu lacks "${want}"`);
        }
        if (items.filter((x) => /\p{Extended_Pictographic}/u.test(x)).length < 6) failures.push(`${where}: message menu lacks the reaction row`);
        await page.keyboard.press('Escape');
        await page.waitForTimeout(150);
        const view = page.locator('[data-test="interactive-list"] button').first();
        if (await view.count()) {
            await view.scrollIntoViewIfNeeded();
            await view.click();
            if (!(await page.locator('[role="dialog"]').first().isVisible({ timeout: 3000 }).catch(() => false))) failures.push(`${where}: "View options" sheet did not open`);
            await page.keyboard.press('Escape');
        }

        // Sticker tray: opens with the library (the fixture's sticker is in it).
        await page.click('[data-test="sticker-tray-button"]');
        if (!(await page.locator('[data-test="sticker-tray"] [data-test="sticker-item"]').first().waitFor({ state: 'visible', timeout: 8000 }).then(() => true).catch(() => false))) {
            failures.push(`${where}: sticker tray shows no stickers`);
            if (SHOTS) await page.screenshot({ path: join(SHOTS, `failed-stickers-${theme}-${width}.png`) });
        }
        else if (SHOTS && width > 500) await page.screenshot({ path: join(SHOTS, `livechat-${theme}-${width}-stickers.png`) });
        await page.keyboard.press('Escape');
        await page.waitForTimeout(150);

        // Ctrl+K focuses the chat search (wide screens keep the chat open).
        if (width > 500) {
            await page.locator('[data-test="chat-stream"]').click({ position: { x: 5, y: 5 } });
            await page.keyboard.press('Control+k');
            await page.waitForTimeout(200);
            const focused = await page.evaluate(() => document.activeElement?.getAttribute('aria-label') ?? document.activeElement?.tagName);
            if (focused !== 'Search conversations' && focused !== 'बातचीत खोजें') failures.push(`${where}: Ctrl+K did not focus the chat search (${focused})`);
        }
        if (errors.length) failures.push(`${where}: page errors: ${errors.slice(0, 3).join(' | ')}`);
        await ctx.close();
    }
}
await browser.close();

if (failures.length) {
    console.error('Live Chat UI checks failed:\n- ' + failures.join('\n- '));
    process.exit(1);
}
console.log('Live Chat UI checks passed (light/dark, 1440/390 px, every message kind, no sideways scrolling).');
