#!/usr/bin/env node
// Renders public/favicon.svg into the PWA icons (public/icons/*.png) with headless Chromium.
//   node scripts/make-pwa-icons.mjs
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { chromium } from 'playwright-core';

const root = join(import.meta.dirname, '..');
const svg = readFileSync(join(root, 'public/favicon.svg'), 'utf8');
const b = await chromium.launch({ args: ['--no-sandbox'] });
const page = await b.newPage();
for (const [name, size, pad, bg] of [['icon-192', 192, 0, 'transparent'], ['icon-512', 512, 0, 'transparent'], ['maskable-512', 512, 0.12, '#0f9f6e'], ['badge-96', 96, 0, 'transparent']]) {
    await page.setViewportSize({ width: size, height: size });
    const inner = Math.round(size * (1 - pad * 2));
    await page.setContent(`<html><body style="margin:0;background:${bg};display:grid;place-items:center;width:${size}px;height:${size}px">${svg.replace('<svg ', `<svg width="${inner}" height="${inner}" `)}</body></html>`);
    await page.screenshot({ path: join(root, `public/icons/${name}.png`), omitBackground: bg === 'transparent' });
}
await b.close();
