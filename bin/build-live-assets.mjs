import { copyFile, mkdir } from 'node:fs/promises';

const assets = new URL('../public/assets/', import.meta.url);
await mkdir(assets, { recursive: true });
await copyFile(
    new URL('../node_modules/monkeysjs/dist/monkeysjs.min.js', import.meta.url),
    new URL('monkeysjs.min.js', assets),
);
