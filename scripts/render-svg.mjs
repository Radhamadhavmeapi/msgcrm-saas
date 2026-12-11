// Rasterise an SVG to a transparent PNG (app icon generation): node scripts/render-svg.mjs <in.svg> <out.png> [width=1024]
// CSS media queries are ignored, so dark-mode-only parts of an SVG (e.g. the M's halo) are left out.
import { Resvg } from '@resvg/resvg-js';
import { readFileSync, writeFileSync } from 'node:fs';

const [, , input, output, width = '1024'] = process.argv;
if (!input || !output) {
    console.error('usage: render-svg.mjs <in.svg> <out.png> [width]');
    process.exit(2);
}
const png = new Resvg(readFileSync(input), { fitTo: { mode: 'width', value: Number(width) }, background: 'rgba(0,0,0,0)' }).render().asPng();
writeFileSync(output, png);
