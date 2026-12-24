/* Capture examples from the running Next site. Requires playwright-core and sharp.
 * See docs/SECTION_EDITOR.md for the capture workflow. This script never writes CMS data. */
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright-core');
const sharp = require('sharp');

const root = path.resolve(__dirname, '..', '..');
const output = path.join(root, 'backend', 'public', 'section-previews');
const site = process.env.PREVIEW_FRONTEND_URL || 'http://localhost:3000';
const api = process.env.PREVIEW_API_URL || 'http://127.0.0.1:8000/api/frontend';
const chrome = process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const examples = new Map();

function add(type, slug, id, url, source) {
  if (!type || !id) return;
  const list = examples.get(type) || [];
  list.push({ type, slug, id, url, source });
  examples.set(type, list);
}

async function json(url) {
  const response = await fetch(url);
  if (!response.ok) throw new Error(`${response.status} ${url}`);
  const payload = await response.json();
  return payload.data;
}

async function collect() {
  for (const kind of ['pages', 'service-pages']) {
    const { items } = await json(`${api}/${kind}/slugs`);
    for (const slug of items) {
      const page = await json(`${api}/${kind}/${slug}`);
      const url = kind === 'pages' ? `/${slug}` : `/service/${slug}`;
      for (const section of page.sections || []) add(section.type, slug, section.id, url, kind);
    }
  }
  const folder = path.join(root, 'frontend', 'src', 'data', 'pages');
  for (const filename of fs.readdirSync(folder).filter(name => name.endsWith('.json'))) {
    const slug = path.basename(filename, '.json');
    const data = JSON.parse(fs.readFileSync(path.join(folder, filename), 'utf8'));
    for (const section of data.sections || []) add(section.type, slug, section.id, slug === 'home' ? '/' : `/${slug}`, 'static');
  }
  add('floatingCtas', 'site', 'floating-ctas', '/', 'site');
}

async function capture() {
  await collect();
  fs.mkdirSync(output, { recursive: true });
  const browser = await chromium.launch({ executablePath: chrome, headless: true, args: ['--no-sandbox'] });
  const page = await browser.newPage({ viewport: { width: 1360, height: 900 }, deviceScaleFactor: 1 });
  const types = [...examples.keys()].sort();
  const done = new Set(fs.readdirSync(output).filter(name => name.endsWith('.webp')).map(name => path.basename(name, '.webp')));
  const failed = new Map();
  const manifest = {};
  for (const type of done) {
    const source = examples.get(type)?.[0];
    if (source) manifest[type] = { url: source.url, sectionId: source.id, source: source.source };
  }
  let currentUrl = '';

  // Group by URL to avoid reloading long pages for every section.
  const candidates = [...examples.values()].flat().sort((a, b) => a.url.localeCompare(b.url));
  for (const candidate of candidates) {
    if (done.has(candidate.type)) continue;
    console.log(`trying ${candidate.type} from ${candidate.url}`);
    try {
      if (currentUrl !== candidate.url) {
        await page.goto(site + candidate.url, { waitUntil: 'domcontentloaded', timeout: 60000 });
        await page.waitForTimeout(450);
        await page.addStyleTag({ content: 'html, body, * { scroll-behavior: auto !important; animation-duration: 0s !important; transition-duration: 0s !important; } body > header, body > footer, body > .floating-ctas, body > .lead-overlay, body > .lead-sidebar { visibility: hidden !important; }' });
        currentUrl = candidate.url;
      }
      let target;
      if (candidate.type === 'floatingCtas') {
        await page.addStyleTag({ content: 'body > .floating-ctas, body > .lead-sidebar { visibility: visible !important; }' });
        await page.locator('.floating-ctas .quote-btn').click();
        target = page.locator('body > .lead-sidebar').first();
      } else if (candidate.type === 'blogsHero') {
        target = page.locator('body > section.blogs-hero').first();
      } else {
        target = page.locator(`body > [id="${candidate.id.replaceAll('"', '\\"')}"]`).first();
        if (!await target.count()) {
          // Many frontend-owned static components omit the sectionId prop on
          // their root. Their direct body children follow the JSON array order.
          const sectionIds = candidate.source === 'static'
            ? JSON.parse(fs.readFileSync(path.join(root, 'frontend', 'src', 'data', 'pages', `${candidate.slug}.json`), 'utf8')).sections.map(s => s.id)
            : (await json(`${api}/${candidate.source}/${candidate.slug}`)).sections.map(s => s.id);
          const index = sectionIds.indexOf(candidate.id);
          const rootIndices = await page.locator('body').evaluate(body => {
            const children = [...body.children];
            const start = children.findIndex(el => el.tagName === 'HEADER');
            const end = children.findIndex(el => el.tagName === 'FOOTER');
            return children.map((el, i) => ({ el, i }))
              .filter(({ el, i }) => i > start && i < end && el.tagName !== 'SCRIPT')
              .map(({ i }) => i);
          });
          if (index < 0 || rootIndices.length !== sectionIds.length) throw new Error(`Root count mismatch: ${rootIndices.length} vs ${sectionIds.length}`);
          target = page.locator('body > *').nth(rootIndices[index]);
        }
      }
      await target.evaluate(el => window.scrollTo(0, el.getBoundingClientRect().top + window.scrollY));
      await page.waitForTimeout(250);
      const box = await target.boundingBox();
      if (!box || box.width < 100 || box.height < 35) throw new Error('Section has no usable bounding box');
      const x = Math.max(0, box.x);
      const y = Math.max(0, box.y);
      const width = Math.min(box.width, 1360 - x);
      const height = Math.min(box.height, 530, 900 - y);
      if (height < 35 || width < 100) throw new Error('Section is outside viewport after scrolling');
      const raw = await page.screenshot({ clip: { x, y, width, height }, animations: 'disabled', timeout: 10000 });
      await sharp(raw).resize({ width: 960, withoutEnlargement: true }).webp({ quality: 76, effort: 4 }).toFile(path.join(output, `${candidate.type}.webp`));
      manifest[candidate.type] = { url: candidate.url, sectionId: candidate.id, source: candidate.source };
      done.add(candidate.type);
      console.log(`captured ${candidate.type} from ${candidate.url}#${candidate.id}`);
    } catch (error) {
      failed.set(candidate.type, `${candidate.type} ${candidate.url}: ${error.message.split('\n')[0]}`);
    }
  }
  await browser.close();
  fs.writeFileSync(path.join(output, 'manifest.json'), JSON.stringify(manifest, null, 2) + '\n');
  console.log(`Captured ${done.size}/${types.length} types`);
  for (const type of types.filter(type => !done.has(type))) console.error(`MISSING ${type}`);
  for (const error of failed.values()) console.error(error);
  if (done.size !== types.length) process.exitCode = 1;
}

capture().catch(error => { console.error(error); process.exitCode = 1; });
