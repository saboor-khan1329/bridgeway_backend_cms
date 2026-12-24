/* Capture each published CMS section from its own public page. Requires
 * playwright-core and sharp; see docs/SECTION_EDITOR.md. Read-only to CMS. */
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright-core');
const sharp = require('sharp');

const backend = path.resolve(__dirname, '..');
const output = path.join(backend, 'public', 'section-previews', 'pages');
const site = process.env.PREVIEW_FRONTEND_URL || 'http://localhost:3000';
const api = process.env.PREVIEW_API_URL || 'http://127.0.0.1:8000/api/frontend';
const chrome = process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';

async function json(url) {
  const response = await fetch(url);
  if (!response.ok) throw new Error(`${response.status} ${url}`);
  return (await response.json()).data;
}

async function main() {
  const browser = await chromium.launch({ executablePath: chrome, headless: true, args: ['--no-sandbox'] });
  const manifest = {};
  let count = 0;
  let skipped = 0;
  for (const [endpoint, owner] of [['pages', 'content'], ['service-pages', 'service']]) {
    const { items: slugs } = await json(`${api}/${endpoint}/slugs`);
    for (const slug of slugs) {
      const data = await json(`${api}/${endpoint}/${slug}`);
      const url = endpoint === 'pages' ? `/${slug}` : `/service/${slug}`;
      const folder = path.join(output, owner, slug);
      fs.mkdirSync(folder, { recursive: true });
      const sectionList = data.sections || [];
      for (const section of sectionList) manifest[`${owner}/${slug}/${section.id}`] = { url, type: section.type };
      if (sectionList.every(section => fs.existsSync(path.join(folder, `${section.id}.webp`)))) {
        count += sectionList.length;
        continue;
      }
      const page = await browser.newPage({ viewport: { width: 1360, height: 900 }, deviceScaleFactor: 1 });
      try {
        await page.goto(site + url, { waitUntil: 'domcontentloaded', timeout: 15000 });
        await page.addStyleTag({ content: 'html, body, * { scroll-behavior:auto!important;animation-duration:0s!important;transition-duration:0s!important } body > header, body > footer, body > .floating-ctas, body > .lead-overlay, body > .lead-sidebar { visibility:hidden!important }' });
      } catch (error) {
        console.error(`Could not open ${url}: ${error.message.split('\n')[0]}`);
        skipped += data.sections?.length || 0;
        await page.close();
        continue;
      }
      for (const section of sectionList) {
        const filename = path.join(folder, `${section.id}.webp`);
        if (fs.existsSync(filename)) { count++; continue; }
        try {
          let target = page.locator(`body > [id="${section.id.replaceAll('"', '\\"')}"]`).first();
          if (!await target.count() && section.type === 'blogsHero') target = page.locator('body > section.blogs-hero').first();
          if (!await target.count() && section.type === 'portTabs') target = page.locator('body > section.port-tabs-wrap-sp').first();
          if (!await target.count() && section.type === 'contactHero') target = page.locator('body > section.contact-hero').first();
          if (!await target.count()) throw new Error('No matching root element');
          await target.evaluate(el => window.scrollTo(0, el.getBoundingClientRect().top + window.scrollY));
          await page.waitForTimeout(100);
          const box = await target.boundingBox();
          if (!box) throw new Error('No visible bounds');
          const x = Math.max(0, box.x), y = Math.max(0, box.y);
          const width = Math.min(box.width, 1360 - x), height = Math.min(box.height, 530, 900 - y);
          if (width < 100 || height < 35) throw new Error('Bounds too small');
          const raw = await page.screenshot({ clip: { x, y, width, height }, animations: 'disabled', timeout: 10000 });
          await sharp(raw).resize({ width: 960, withoutEnlargement: true }).webp({ quality: 76, effort: 4 }).toFile(filename);
          count++;
        } catch (error) {
          skipped++;
          console.error(`Skipped ${owner}/${slug}/${section.id}: ${error.message.split('\n')[0]}`);
        }
      }
      console.log(`${owner}/${slug}: ${count} captures, ${skipped} skipped total`);
      await page.close();
    }
  }
  await browser.close();
  fs.writeFileSync(path.join(output, 'manifest.json'), JSON.stringify(manifest, null, 2) + '\n');
  console.log(`Captured ${count} page sections; skipped ${skipped}.`);
  if (skipped) process.exitCode = 1;
}

main().catch(error => { console.error(error); process.exitCode = 1; });
