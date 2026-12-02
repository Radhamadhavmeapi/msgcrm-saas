#!/usr/bin/env node
// SVG -> PNG for email logos (email clients do not show SVG).
// Usage: node scripts/svg-to-png.mjs <in.svg> <out.png> [height=160]
// Runs from a queued job (PHP-FPM cannot spawn processes). The SVG is already sanitized on upload;
// resvg never loads external resources or runs scripts anyway.
import { readFileSync, writeFileSync } from 'node:fs';
import { Resvg } from '@resvg/resvg-js';

const [input, output, height = '160'] = process.argv.slice(2);
if (!input || !output) {
    console.error('usage: svg-to-png.mjs <in.svg> <out.png> [height]');
    process.exit(2);
}
const h = Math.min(Math.max(parseInt(height, 10) || 160, 16), 1024);
const png = new Resvg(readFileSync(input), {
    fitTo: { mode: 'height', value: h },
    font: { loadSystemFonts: true },
    background: 'rgba(0,0,0,0)',
}).render();
if (png.width > 4000) {
    console.error(`too wide: ${png.width}px`);
    process.exit(3);
}
writeFileSync(output, png.asPng());
console.log(`${png.width}x${png.height}`);
