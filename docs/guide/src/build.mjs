// Builds docs/guide/ownbook-guide-<lang>.html (pictures, fonts and styles inside the file)
// and docs/guide/ownbook-guide-<lang>.pdf from src/<lang>.html, src/guide.css, img/ and fonts/.
// Run: cd docs/guide/src && npm install && npm run build   (or: node build.mjs ar)
//
// The PDF is printed one chapter at a time and then joined. Printing the whole Arabic
// guide in one go made Chromium lose Arabic letter joining on later pages.
import chromium from '@sparticuz/chromium';
import { chromium as pw } from 'playwright-core';
import { PDFDocument, StandardFonts, rgb } from 'pdf-lib';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const src = path.dirname(fileURLToPath(import.meta.url));
const out = path.resolve(src, '..');
const css = fs.readFileSync(path.join(src, 'guide.css'), 'utf8');
const langs = process.argv.slice(2).length ? process.argv.slice(2) : ['en', 'ar'];
const inline = (rel, type) => {
  const file = path.join(out, rel);
  if (!fs.existsSync(file)) throw new Error(`missing file ${rel}`);
  return `data:${type};base64,${fs.readFileSync(file).toString('base64')}`;
};

const browser = await pw.launch({ executablePath: await chromium.executablePath(), args: chromium.args, headless: true });
for (const lang of langs) {
  let html = fs.readFileSync(path.join(src, `${lang}.html`), 'utf8').replace('/*CSS*/', css);
  html = html.replace(/src="(img\/[^"]+)"/g, (m, rel) => `src="${inline(rel, rel.endsWith('.png') ? 'image/png' : 'image/jpeg')}"`);
  html = html.replace(/url\((fonts\/[^)]+\.woff2)\)/g, (m, rel) => `url(${inline(rel, 'font/woff2')})`);
  const htmlFile = path.join(out, `ownbook-guide-${lang}.html`);
  fs.writeFileSync(htmlFile, html);

  // Split into the cover with contents, then one part per chapter (each starts with <h2 id=).
  const start = html.indexOf('<main>') + '<main>'.length, end = html.indexOf('</main>');
  const head = html.slice(0, start), foot = html.slice(end);
  const body = html.slice(start, end);
  const cuts = [...body.matchAll(/<h2 id="/g)].map(m => m.index);
  const parts = [body.slice(0, cuts[0]), ...cuts.map((c, i) => body.slice(c, cuts[i + 1]))]
    .map(p => p.replace(/href="#[^"]*"/g, ''));

  const merged = await PDFDocument.create();
  merged.setTitle(html.match(/<title>([^<]*)<\/title>/)[1]);
  merged.setAuthor('Quantum Billing, LLC');
  merged.setLanguage(lang);
  const page = await browser.newPage();
  for (const part of parts) {
    const tmp = path.join(out, `.part-${lang}.html`);
    fs.writeFileSync(tmp, head + part + foot);
    await page.goto('file://' + tmp, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    const broken = await page.evaluate(() => [...document.images].filter(i => !i.complete || i.naturalWidth === 0).length);
    if (broken) throw new Error(`${lang}: ${broken} pictures did not load`);
    const pdf = await PDFDocument.load(await page.pdf({ format: 'A4', printBackground: true, preferCSSPageSize: true }));
    for (const p of await merged.copyPages(pdf, pdf.getPageIndices())) merged.addPage(p);
    fs.unlinkSync(tmp);
  }
  await page.close();

  const font = await merged.embedFont(StandardFonts.Helvetica);
  const pages = merged.getPages();
  pages.forEach((p, i) => {
    if (i === 0) return;
    const text = `Ownbook  ·  ${i + 1} / ${pages.length}`;
    const w = font.widthOfTextAtSize(text, 8);
    p.drawText(text, { x: (p.getWidth() - w) / 2, y: 22, size: 8, font, color: rgb(0.53, 0.53, 0.53) });
  });
  fs.writeFileSync(path.join(out, `ownbook-guide-${lang}.pdf`), await merged.save());
  console.log(`${lang}: ownbook-guide-${lang}.html (${Math.round(fs.statSync(htmlFile).size / 1024)} KB) and PDF (${pages.length} pages)`);
}
await browser.close();
