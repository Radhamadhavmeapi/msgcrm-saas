#!/usr/bin/env node
// Help-centre screenshots → public/docs-img/<section>/<name>.webp (Playwright, bundled Chromium).
//
//   php artisan msgsaas:docs-demo                  # once: demo data for the shots (DEV only, refuses on live)
//   node scripts/docs-screenshots.mjs              # every shot in scripts/docs-shots/*.json
//   node scripts/docs-screenshots.mjs campaigns    # only shots whose file or spec name contains "campaigns" (comma list ok)
//
// Runs against the DEV app (DOCS_BASE, default http://127.0.0.1:8098) with the dev logins in ~/.secrets-dev
// (DOCS_SECRETS). Light mode, 1280 px desktop / 390 px mobile. Before each shot it masks phone numbers
// (+91 98XXX XX210) and dev e-mail domains, then draws a rounded highlight around the element the step is about.
// It never clicks anything that sends, pays or deletes: the specs only open pages and dialogs.
// DOCS_DEBUG=1 saves a PNG of the page in storage/docs-debug/ when a step fails.
// Spec format: scripts/docs-shots/README.md. Passwords are read from the secrets file and never printed.
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync, readdirSync, writeFileSync, existsSync } from 'node:fs';
import { homedir } from 'node:os';
import { dirname, join } from 'node:path';
import { chromium } from 'playwright-core';

const ROOT = join(import.meta.dirname, '..');
const BASE = process.env.DOCS_BASE ?? 'http://127.0.0.1:8098';
const OUT = join(ROOT, 'public', 'docs-img'); // not public/docs/: a real folder there makes nginx answer /docs itself
const SPECS = join(ROOT, 'scripts', 'docs-shots');
const filter = process.argv[2] ?? '';
const VIEWPORTS = { desktop: { width: 1280, height: 800 }, mobile: { width: 390, height: 844 } };

if (!/^http:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE) && !process.env.DOCS_ALLOW_REMOTE) {
    console.error(`Refusing to run against ${BASE}: screenshots are taken on the local DEV app only.`);
    process.exit(1);
}

function logins() {
    const file = process.env.DOCS_SECRETS ?? join(homedir(), '.secrets-dev');
    const out = {};
    for (const line of readFileSync(file, 'utf8').split('\n')) {
        const m = line.match(/^([^#=\s]+@[^=\s]+)=(.+)$/);
        if (!m) continue;
        const role = m[1].startsWith('admin@') ? 'admin' : m[1].startsWith('reseller@') ? 'reseller' : m[1].startsWith('diya.patel@') ? 'demo' : m[1].startsWith('new.owner@') ? 'unverified' : m[1].startsWith('kabir.mehta@') ? 'starter' : null;
        if (role) out[role] = { email: m[1], password: m[2] };
    }
    // "demo-fresh": the demo owner without dismissing the first-login product tour (msgsaas:docs-demo resets it).
    if (out.demo) out['demo-fresh'] = out.demo;

    return out;
}

/** Record ids for "{placeholder}" paths, from the dev demo data. */
function placeholders() {
    try {
        return JSON.parse(execFileSync('php', ['artisan', 'msgsaas:docs-demo', '--ids'], { cwd: ROOT, encoding: 'utf8' }).trim().split('\n').pop());
    } catch (e) {
        console.warn('Could not read demo ids (run php artisan msgsaas:docs-demo):', e.message.split('\n')[0]);

        return {};
    }
}

function loadSpecs() {
    const shots = [];
    for (const f of readdirSync(SPECS).filter((x) => x.endsWith('.json')).sort()) {
        for (const s of JSON.parse(readFileSync(join(SPECS, f), 'utf8'))) shots.push({ ...s, spec: f });
    }

    // Tour shots first: once any demo login dismisses the tour it is gone until the next msgsaas:docs-demo.
    return shots.filter((s) => !filter || filter.split(',').some((f) => s.file.includes(f) || s.spec.includes(f))).sort((a, b) => (b.as === 'demo-fresh') - (a.as === 'demo-fresh'));
}

function locate(page, l) {
    if (Array.isArray(l)) return l.map((x) => locate(page, x));
    let loc;
    if (l.role) loc = page.getByRole(l.role, { name: l.name, exact: l.exact ?? false });
    else if (l.text) loc = page.getByText(l.text, { exact: l.exact ?? false });
    else if (l.label) loc = page.getByLabel(l.label, { exact: l.exact ?? false });
    else if (l.placeholder) loc = page.getByPlaceholder(l.placeholder, { exact: l.exact ?? false });
    else if (l.testid) loc = page.locator(`[data-test="${l.testid}"]`);
    else if (l.css) loc = page.locator(l.css);
    else throw new Error(`Bad locator ${JSON.stringify(l)}`);
    if (l.within) loc = locate(page, l.within).locator(loc);

    return l.nth !== undefined ? loc.nth(l.nth) : loc.filter({ visible: true }).first();
}

async function act(page, a, login) {
    if (a.confirmPassword) {
        // Settings → Security asks for the password first (valid 3 hours); fill it only if that page is showing.
        if (await page.locator('[data-test="confirm-password-button"]').count()) {
            await page.fill('#password', login.password);
            await Promise.all([page.waitForURL((u) => !u.pathname.includes('confirm-password'), { timeout: 15000 }), page.click('[data-test="confirm-password-button"]')]);
            await page.waitForLoadState('networkidle');
        }
    } else if (a.click && a.dispatch) {
        await locate(page, a.click).dispatchEvent('click', {}, { timeout: 8000 }); // element covered by an overlapping pane
    } else if (a.click) await locate(page, a.click).click({ timeout: 8000 });
    else if (a.hover) await locate(page, a.hover).hover({ timeout: 8000 });
    else if (a.fill) await locate(page, a.fill).fill(a.value ?? '', { timeout: 8000 });
    else if (a.type) await locate(page, a.type).pressSequentially(a.value ?? '', { delay: 30, timeout: 8000 });
    else if (a.check) await locate(page, a.check).check({ timeout: 8000 });
    else if (a.select) await locate(page, a.select).selectOption(a.value, { timeout: 8000 });
    else if (a.press) await page.keyboard.press(a.press);
    else if (a.scroll) await locate(page, a.scroll).scrollIntoViewIfNeeded({ timeout: 8000 });
    else if (a.goto) await page.goto(BASE + a.goto, { waitUntil: 'networkidle' });
    else if (a.wait) await page.waitForTimeout(a.wait);
    else if (a.waitFor) await locate(page, a.waitFor).waitFor({ timeout: 10000 });
    else throw new Error(`Unknown action ${JSON.stringify(a)}`);
    await page.waitForTimeout(a.settle ?? 350);
}

/** Masks phone numbers and dev e-mail domains in text and form fields. */
async function mask(page) {
    await page.evaluate(() => {
        const masked = (m) => {
            const d = m.replace(/\D/g, '');
            const local = d.length === 12 ? d.slice(2) : d;

            return `+91 ${local.slice(0, 2)}XXX XX${local.slice(-3)}`;
        };
        const fix = (s) =>
            s
                .replace(/(?<![\d+])(?:\+?91[\s-]?)?[6-9]\d{4}[\s-]?\d{5}(?!\d)/g, masked)
                .replace(/@dev\.msgsaas\.test/g, '@example.in')
                .replace(/@demo\.msgcrm\.in/g, '@example.in');
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        for (let n = walker.nextNode(); n; n = walker.nextNode()) {
            const v = fix(n.nodeValue);
            if (v !== n.nodeValue) n.nodeValue = v;
        }
        document.querySelectorAll('input, textarea').forEach((el) => {
            const v = fix(el.value ?? '');
            if (v !== el.value) el.value = v;
        });
    });
}

async function highlight(page, spec) {
    const list = (Array.isArray(spec) ? spec : [spec]).filter(Boolean);
    for (const l of list) {
        const loc = locate(page, l);
        await loc.scrollIntoViewIfNeeded({ timeout: 8000 });
        const box = await loc.boundingBox();
        if (!box) throw new Error(`Highlight target not visible: ${JSON.stringify(l)}`);
        await page.evaluate(({ x, y, width, height }) => {
            const pad = 6;
            const d = document.createElement('div');
            d.className = '__docs-hl';
            Object.assign(d.style, {
                position: 'fixed', left: `${x - pad}px`, top: `${y - pad}px`, width: `${width + pad * 2}px`, height: `${height + pad * 2}px`,
                border: '3px solid #f97316', borderRadius: '12px', boxShadow: '0 0 0 4px rgba(249,115,22,.25), 0 6px 18px rgba(249,115,22,.35)',
                zIndex: 2147483647, pointerEvents: 'none',
            });
            document.body.appendChild(d);
        }, box);
    }
}

/** PNG buffer → WebP (quality 0.82) using the browser's own encoder: no native image library needed. */
async function toWebp(encoder, png) {
    const dataUrl = await encoder.evaluate(async (b64) => {
        const img = new Image();
        img.src = `data:image/png;base64,${b64}`;
        await img.decode();
        const c = document.createElement('canvas');
        c.width = img.naturalWidth;
        c.height = img.naturalHeight;
        c.getContext('2d').drawImage(img, 0, 0);

        return c.toDataURL('image/webp', 0.82);
    }, png.toString('base64'));

    return Buffer.from(dataUrl.split(',')[1], 'base64');
}

async function newContext(browser, who, viewport, creds, sessions) {
    const mobile = viewport === 'mobile';
    const key = `${who}:${viewport}`;
    if (sessions[key]) return sessions[key];
    const ctx = await browser.newContext({
        viewport: VIEWPORTS[viewport],
        deviceScaleFactor: mobile ? 2 : 1.25,
        isMobile: mobile,
        hasTouch: mobile,
        colorScheme: 'light',
        locale: 'en-IN',
        timezoneId: 'Asia/Kolkata',
        reducedMotion: 'reduce',
    });
    const host = new URL(BASE).hostname;
    await ctx.addCookies([{ name: 'appearance', value: 'light', domain: host, path: '/' }, { name: 'locale', value: 'en', domain: host, path: '/' }]);
    await ctx.addInitScript(() => {
        localStorage.setItem('appearance', 'light');
        // Headless Chromium says "denied"; the app only shows its notification prompt while it is "default".
        if (typeof Notification !== 'undefined') Object.defineProperty(Notification, 'permission', { get: () => 'default' });
        // ...but the "Turn on notifications" card stays dismissed except in the shot about it ("notificationPrompt": true).
        if (!sessionStorage.getItem('docs-prompt')) localStorage.setItem('chat-alerts-prompt-dismissed', String(Date.now()));
        // Announcements are dismissed per id + update time: report every one as dismissed.
        const get = Storage.prototype.getItem;
        Storage.prototype.getItem = function (k) {
            return typeof k === 'string' && k.startsWith('announcement-dismissed:') ? '1' : get.call(this, k);
        };
    });
    // Safety net: whatever a spec clicks, requests that could send, pay, approve or delete never leave the browser.
    await ctx.route('**/*', (route) => {
        const req = route.request();
        const path = new URL(req.url()).pathname;
        const risky = req.method() === 'DELETE' || (req.method() !== 'GET' && /(typing|send|messages|checkout|pay|start|launch|approve|reject|resume|pause|retry|quick-send|test|logout|ping|replay|broadcast|post|import|merge|check)/i.test(path) && !/^\/(login|locale|onboarding|messaging\/preview|campaigns\/estimate|automation\/test|user\/confirm-password)$/.test(path));
        if (risky) {
            console.log(`   (blocked ${req.method()} ${path})`);

            return route.abort();
        }

        return route.continue();
    });
    const page = await ctx.newPage();
    if (who !== 'guest') {
        const c = creds[who];
        if (!c) throw new Error(`No login for "${who}" in the secrets file`);
        await page.goto(`${BASE}/login`);
        await page.fill('#email', c.email);
        await page.fill('#password', c.password);
        await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 }), page.click('[data-test="login-button"]')]);
        const xsrf = decodeURIComponent((await ctx.cookies()).find((x) => x.name === 'XSRF-TOKEN')?.value ?? '');
        const headers = { 'X-XSRF-TOKEN': xsrf, Referer: `${BASE}/dashboard`, Accept: 'application/json' };
        await page.request.post(`${BASE}/locale`, { form: { locale: 'en' }, headers });
        if (who !== 'demo-fresh' && who !== 'unverified') await page.request.post(`${BASE}/onboarding`, { form: { tour_done: '1' }, headers });
    }
    sessions[key] = page;

    return page;
}

const creds = logins();
// Fresh demo data (also resets the product tour), then the ids for {placeholders}.
if (!process.env.DOCS_NO_SEED) execFileSync('php', ['artisan', 'msgsaas:docs-demo'], { cwd: ROOT, stdio: 'ignore' });
const ids = placeholders();
const shots = loadSpecs();
const browser = await chromium.launch({ args: ['--no-sandbox', '--font-render-hinting=none'] });
const encoder = await (await browser.newContext()).newPage();
const sessions = {};
const manifestFile = join(OUT, 'manifest.json');
const manifest = existsSync(manifestFile) ? JSON.parse(readFileSync(manifestFile, 'utf8')) : {};
const failed = [];
let done = 0;

for (const s of shots) {
    const viewport = s.viewport ?? 'desktop';
    for (let attempt = 1; attempt <= 2; attempt++) try {
        // Dialog-opening specs leave state behind, so every shot gets a fresh page in the logged-in context.
        const base = await newContext(browser, s.as ?? 'demo', viewport, creds, sessions);
        const page = await base.context().newPage();
        try {
            const path = (s.path ?? '/dashboard').replace(/\{(\w+)\}/g, (_, k) => {
                if (ids[k] === undefined) throw new Error(`Unknown placeholder {${k}}`);

                return ids[k];
            });
            // "sidebar": "collapsed" gives wide pages (Live Chat) room at 1280 px; every other shot has the menu open.
            await page.context().addCookies([{ name: 'sidebar_state', value: s.sidebar === 'collapsed' ? 'false' : 'true', domain: new URL(BASE).hostname, path: '/' }]);
            if (s.notificationPrompt) await page.addInitScript(() => { sessionStorage.setItem('docs-prompt', '1'); localStorage.removeItem('chat-alerts-prompt-dismissed'); });
            await page.goto(BASE + path, { waitUntil: 'networkidle', timeout: 30000 });
            await page.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation-duration:0s!important;animation-delay:0s!important;caret-color:transparent!important} [data-sonner-toaster]{display:none!important}' });
            await page.waitForTimeout(500);
            for (const a of s.actions ?? []) {
                try {
                    await act(page, a, creds[s.as ?? 'demo']);
                } catch (e) {
                    if (process.env.DOCS_DEBUG) await page.screenshot({ path: join(ROOT, 'storage', 'docs-debug', s.file.replace(/\//g, '_') + '.png') }).catch(() => {});
                    throw new Error(`${JSON.stringify(a)} → ${e.message.split('\n')[0]}`);
                }
            }
            await page.waitForTimeout(300);
            await mask(page);
            if (s.highlight) await highlight(page, s.highlight);
            let png;
            if (s.clip) {
                const el = locate(page, s.clip);
                const box = await el.boundingBox();
                if (!box) throw new Error('Clip target not visible');
                const vp = page.viewportSize();
                const pad = s.pad ?? 16;
                const x = Math.max(0, box.x - pad);
                const y = Math.max(0, box.y - pad);
                png = await page.screenshot({ clip: { x, y, width: Math.min(vp.width - x, box.width + pad * 2), height: Math.min(vp.height - y, box.height + pad * 2) } });
            } else {
                png = await page.screenshot({ fullPage: !!s.full });
            }
            const webp = await toWebp(encoder, png);
            const file = join(OUT, s.file);
            mkdirSync(dirname(file), { recursive: true });
            writeFileSync(file, webp);
            manifest[s.file] = { kb: Math.round(webp.length / 1024), viewport, at: new Date().toISOString().slice(0, 10) };
            done++;
            console.log(`✓ ${s.file} (${Math.round(webp.length / 1024)} KB)`);
            break;
        } finally {
            await page.close();
        }
    } catch (e) {
        if (attempt === 1) continue; // one retry: dialogs and lazy data sometimes need a second go
        failed.push(`${s.file} [${s.spec}]: ${e.message.split('\n')[0]}`);
        console.log(`✗ ${s.file}: ${e.message.split('\n')[0]}`);
    }
}

writeFileSync(manifestFile, JSON.stringify(Object.fromEntries(Object.entries(manifest).sort()), null, 1));
await browser.close();
console.log(`\n${done}/${shots.length} screenshots written to public/docs-img`);
if (failed.length) {
    console.log(`\nFailed (${failed.length}):\n- ${failed.join('\n- ')}`);
    process.exit(1);
}
