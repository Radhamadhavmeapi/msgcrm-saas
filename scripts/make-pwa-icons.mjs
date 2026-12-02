#!/usr/bin/env node
// Renders the MsgCRM icon (public/brand/msgcrm-icon.svg) into the maskable + badge PWA icons with
// headless Chromium. icon-192/512 come straight from the brand kit (public/brand/png).
//   node scripts/make-pwa-icons.mjs
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { chromium } from 'playwright-core';

const root = join(import.meta.dirname, '..');
const svg = readFileSync(join(root, 'public/brand/msgcrm-icon.svg'), 'utf8');
const b = await chromium.launch({ args: ['--no-sandbox'] });
const page = await b.newPage();
for (const [name, size, pad, bg] of [['maskable-512', 512, 0.16, '#ffffff'], ['badge-96', 96, 0.04, 'transparent']]) {
    await page.setViewportSize({ width: size, height: size });
    const inner = Math.round(size * (1 - pad * 2));
    await page.setContent(`<html><body style="margin:0;background:${bg};display:grid;place-items:center;width:${size}px;height:${size}px">${svg.replace('<svg ', `<svg width="${inner}" height="${inner}" `)}</body></html>`);
    await page.screenshot({ path: join(root, `public/icons/${name}.png`), omitBackground: bg === 'transparent' });
}
await b.close();
