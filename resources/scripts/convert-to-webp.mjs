import sharp from 'sharp';
import fs from 'node:fs';
import path from 'node:path';

const [, , inputPath, outputPath, maxWidthArg, qualityArg, isLogoArg] = process.argv;

if (!inputPath || !outputPath) {
    console.error('Usage: node convert-to-webp.mjs <input> <output> [maxWidth] [quality] [isLogo]');
    process.exit(1);
}

const maxWidth = parseInt(maxWidthArg || '1600', 10);
const quality = parseInt(qualityArg || '80', 10);
const isLogo = isLogoArg === '1';

fs.mkdirSync(path.dirname(outputPath), { recursive: true });

let pipeline = sharp(inputPath).rotate();
const meta = await pipeline.metadata();

if (maxWidth > 0 && meta.width && meta.width > maxWidth) {
    pipeline = pipeline.resize({ width: maxWidth, withoutEnlargement: true });
}

const webpOptions = isLogo
    ? { quality, alphaQuality: 100, effort: 6 }
    : { quality, effort: 6 };

const info = await pipeline.webp(webpOptions).toFile(outputPath);

console.log(JSON.stringify({
    width: info.width,
    height: info.height,
    size: info.size,
}));
