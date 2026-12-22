/** Real-browser check that text stays readable when the reader's computer is in dark mode. */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const css = ['content.css', 'app.css', 'tree.css', 'settings.css']
 .map(file => fs.readFileSync(path.join(__dirname, '../assets', file), 'utf8')).join('\n');

// The tokens wp_app_head() prints for the default admin colours. The primary is the same in both modes (akirk/wp-app, wp_app_get_color_scheme_variables()).
const tokens = `
:root { --wp-app-color-primary: #2271b1; --wp-app-color-on-primary: #fff; --wp-app-color-scheme: light; --wp-app-color-background: #f6f7f7; --wp-app-color-surface: #fff; --wp-app-color-surface-alt: #f0f0f1; --wp-app-color-text: #1d2327; --wp-app-color-muted: #646970; --wp-app-color-border: #dcdcde; }
@media (prefers-color-scheme: dark) { :root { --wp-app-color-scheme: dark; --wp-app-color-background: #101517; --wp-app-color-surface: #1d2327; --wp-app-color-surface-alt: #2c3338; --wp-app-color-text: #f0f0f1; --wp-app-color-muted: #a7aaad; --wp-app-color-border: #3c434a; } }`;

// The class structure rendered by templates/all.php, Calendar.php, Interactive_Tree.php and interactive-tree.js.
const body = `
<ul class="familypedia-person-list"><li><span class="familypedia-person-list__meta">(1900–1980)</span> <span class="familypedia-stub-badge">Stub</span></li></ul>
<p><a href="#x">person link</a> <button class="familypedia-button familypedia-button--primary">Save</button></p>
<aside class="familypedia-infobox"><h2 class="familypedia-infobox__title"><span>infobox</span></h2><a href="#x">infobox link</a> <a class="familypedia-link--missing" href="#x">infobox missing link</a> <a class="familypedia-link--external" href="#x">infobox external link</a></aside>
<p><a class="familypedia-link--external" href="#x">external link</a> <a class="familypedia-link--missing" href="#x">missing link</a> <span class="familypedia-download-check">downloaded</span></p>
<button class="familypedia-button familypedia-settings__remove">Remove site</button>
<section class="familypedia-calendar-month">
 <header class="familypedia-calendar-month__header"><a class="familypedia-calendar-month__nav" href="#x">‹</a><h2>May</h2></header>
 <table><thead><tr><th>Monday</th><th>Tuesday</th></tr></thead><tbody><tr>
  <td class="familypedia-calendar-month__day"><time class="familypedia-calendar-month__date">1</time><ul class="familypedia-calendar-month__events"><li>birthday event</li></ul></td>
  <td class="familypedia-calendar-month__day familypedia-calendar-month__day--empty"><time class="familypedia-calendar-month__date">2</time></td>
 </tr></tbody></table>
</section>
<div class="familypedia-explorer">
 <div class="familypedia-explorer__tools"><label>Focus</label><button class="familypedia-button">Zoom</button></div>
 <div class="familypedia-explorer__body">
  <div class="familypedia-explorer__display-controls"><button class="familypedia-button">Full</button></div>
  <div class="familypedia-explorer__viewport"><div class="familypedia-explorer__canvas"><div class="familypedia-explorer__stage">
   <div class="familypedia-explorer__card" style="left:60px;top:80px"><button data-person="1"><span class="familypedia-explorer__avatar">AB</span>card name</button><small>card years</small></div>
   <button class="familypedia-explorer__branch" style="left:60px;top:250px">Children +</button>
  </div></div></div>
  <aside class="familypedia-explorer__details">
   <div class="familypedia-explorer__person-header"><button>×</button><h2>panel name</h2><p>panel years</p></div>
   <div class="familypedia-explorer__person-body"><h3>Family</h3><p>panel story</p><a href="#x">panel link</a><dl><dt>Parents</dt><dd><button>parent name</button><small>parent years</small></dd></dl></div>
  </aside>
 </div>
</div>`;

/** Text whose contrast with the nearest painted background is below WCAG AA. */
function unreadable() {
 // color-mix() is reported as color(srgb 0-1), everything else as rgb(0-255).
 const parse = value => { const [r, g, b, a = 1] = value.match(/[\d.]+/g).map(Number); return { rgb: [r, g, b].map(c => value.startsWith('color(') ? c * 255 : c), a }; };
 const over = (top, under) => top.rgb.map((channel, i) => channel * top.a + under[i] * (1 - top.a));
 const luminance = rgb => { const [r, g, b] = rgb.map(c => { c /= 255; return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4; }); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
 const background = element => {
  const under = element.parentElement ? background(element.parentElement) : [255, 255, 255];
  return over(parse(getComputedStyle(element).backgroundColor), under);
 };
 const failures = [];
 const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
 while (walker.nextNode()) {
  const text = walker.currentNode.textContent.trim(), element = walker.currentNode.parentElement;
  if (!text || !element.getClientRects().length) { continue; }
  const behind = background(element), front = over(parse(getComputedStyle(element).color), behind);
  const [light, dark] = [luminance(front), luminance(behind)].sort((a, b) => b - a);
  const ratio = (light + 0.05) / (dark + 0.05);
  if (ratio < 4.5) { failures.push(`${text}: ${ratio.toFixed(2)} (${front.map(Math.round)} on ${behind.map(Math.round)})`); }
 }
 return failures;
}

test('text is readable against its background in dark mode, on wide and narrow screens', { timeout: 60000 }, async () => {
 const browser = await chromium.launch({ headless: true });
 try {
  const page = await browser.newPage({ colorScheme: 'dark' });
  await page.setContent(`<!doctype html><html><head><style>${tokens}\n${css}</style></head><body class="familypedia"><div class="familypedia-page">${body}</div></body></html>`);
  for (const width of [1280, 600]) {
   await page.setViewportSize({ width, height: 900 });
   if (process.env.SCREENSHOT_DIR) { await page.screenshot({ path: path.join(process.env.SCREENSHOT_DIR, `dark-${width}.png`), fullPage: true }); }
   assert.deepEqual(await page.evaluate(unreadable), [], `unreadable at ${width}px`);
  }
 } finally {
  await browser.close();
 }
});
