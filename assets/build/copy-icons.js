// The package also ships ~106 MB of SVG fonts, so copy only what app.min.css uses.
import { copyFileSync, mkdirSync, readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const css = readFileSync(resolve(root, 'public/assets/css/app.min.css'), 'utf8');
const faces = new Set([...css.matchAll(/url\(\/assets\/fonts\/(tabler-icons[^?#)"']*)/g)].map((m) => m[1]));

if (faces.size === 0) {
    throw new Error('No Tabler icon fonts found in app.min.css');
}

const src = resolve(root, 'node_modules/@tabler/icons-webfont/dist/fonts');
const dest = resolve(root, 'public/assets/fonts');

mkdirSync(dest, { recursive: true });

for (const face of faces) {
    copyFileSync(resolve(src, face), resolve(dest, face));
}

console.log(`Copied ${faces.size} Tabler icon fonts to public/assets/fonts`);
