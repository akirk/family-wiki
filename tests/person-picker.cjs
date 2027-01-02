/** Real-browser checks against the existing synthetic PHP fixture; no site/database needed. */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const net = require('node:net');
const path = require('node:path');
const { chromium } = require('playwright');

async function unusedPort() {
 const server = net.createServer();
 await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
 const port = server.address().port;
 await new Promise(resolve => server.close(resolve));
 return port;
}

test('person selection preserves dates and sharing submits the visible branch', { timeout: 60000 }, async () => {
 const port = await unusedPort();
 const root = path.resolve(__dirname, '..');
 const server = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', root, path.join(__dirname, 'person-picker-server.php')], { stdio: ['ignore', 'ignore', 'pipe'] });
 let serverLog = '';
 server.stderr.on('data', data => { serverLog += data; });
 let browser;
 try {
  browser = await chromium.launch({ headless: true });
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  const url = `http://127.0.0.1:${port}`;
  let ready = false;
  for (let i = 0; i < 50; i++) {
   try { const response = await fetch(url); if (response.ok) { ready = true; break; } } catch (_) {}
   await new Promise(resolve => setTimeout(resolve, 50));
  }
  assert(ready, serverLog);
  await page.goto(url);
  await page.locator('[data-family-group="children"] [data-family-add]').click();
  const name = page.locator('[data-family-row] [data-family-field="name"]');
  const birth = page.locator('[data-family-row] [data-family-field="birth"]');
  const death = page.locator('[data-family-row] [data-family-field="death"]');
  const value = async key => page.locator('form').evaluate((form, key) => new FormData(form).get(`relatives[0][${key}]`), key);
  const choose = async (id, label, eventName = 'input') => {
   await name.fill('Synthetic Person ' + id);
   await page.waitForFunction(label => Array.from(document.querySelectorAll('#relative-people option')).some(option => option.value === label), label);
   await name.evaluate((input, {label, eventName}) => { input.value = label; input.dispatchEvent(new Event(eventName, { bubbles: true })); }, {label, eventName});
  };
  await birth.fill('1920');
  await death.fill('1990');
  // Some browsers commit a datalist choice with change, without another input.
  await choose(2, 'Synthetic Person 2 (1923)', 'change');
  assert.equal(await birth.inputValue(), '1923-05-06');
  assert.equal(await death.inputValue(), '2000-10-12');
  assert.equal(await birth.isDisabled(), true);
  assert.equal(await death.isDisabled(), true);
  assert.equal(await value('name'), '#2');
  assert.equal(await value('birth'), null);
  assert.equal(await value('death'), null);

  for (const width of [1280, 320]) {
   await page.setViewportSize({ width, height: 900 });
   for (const input of [birth, death]) {
    assert(await input.evaluate(field => {
     const style = getComputedStyle(field);
     const canvas = document.createElement('canvas').getContext('2d');
     canvas.font = style.font;
     return canvas.measureText(field.value).width <= field.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight) + 1;
    }), `Full ISO date fits at viewport width ${width}`);
   }
  }
  await page.locator('button[type="submit"]').click();
  await page.waitForFunction(() => document.querySelector('[data-family-status]').textContent === 'Review');
  assert.equal(await birth.isDisabled(), true);
  assert.equal(await death.isDisabled(), true);
  await choose(4, 'Synthetic Person 4 (1940)');
  assert.equal(await birth.inputValue(), '1940');
  assert.equal(await birth.isDisabled(), true);
  assert.equal(await death.isDisabled(), false);
  await death.fill('2001');
  await name.focus();
  await name.dispatchEvent('input');
  assert.equal(await birth.isDisabled(), true, 'Refocusing must preserve the selection');
  assert.equal(await death.inputValue(), '2001', 'Repeated selection events preserve missing-date edits');
  assert.equal(await value('birth'), null);
  assert.equal(await value('death'), '2001');
  await name.fill('A new relative');
  assert.equal(await birth.isDisabled(), false);
  assert.equal(await death.isDisabled(), false);
  assert.equal(await birth.inputValue(), '1920');
  assert.equal(await death.inputValue(), '1990');

  // An exact label can already be typed before asynchronous suggestions arrive.
  await name.fill('Synthetic Person 5');
  await page.waitForFunction(() => new FormData(document.querySelector('form')).get('relatives[0][name]') === '#5');
  assert.equal(await birth.isDisabled(), false);
  assert.equal(await death.isDisabled(), false);
  await choose(4, 'Synthetic Person 4 (1940)');
  await death.fill('2001');
  await page.locator('button[type="submit"]').click();
  await page.waitForFunction(() => document.querySelector('[data-family-status]').textContent === 'Saved');
  const saved = page.locator('.familypedia-family-card').filter({ hasText: 'Synthetic Person 4' });
  assert.equal(await saved.locator('small').textContent(), '1940–2001', 'Missing death is saved without changing the recorded birth');
  assert.equal(await page.locator('[data-family-row]').count(), 0);
  // Base navigation repositions the selector while preserving the explicit scope.
  await page.goto(url + '/sharing/new');
  const box = id => page.locator(`input[name="people[]"][value="${id}"]`);
  const picked = () => page.locator('form').evaluate(form => new FormData(form).getAll('people[]').map(Number).sort((a, b) => a - b));
  const settled = () => page.waitForFunction(() => !document.querySelector('form').hasAttribute('aria-busy'));
  const preview = page.locator('[data-sharing-preview-tree]');
  const previewPeople = () => preview.locator('[data-person]').evaluateAll(nodes => [...new Set(nodes.map(node => Number(node.dataset.person)))].sort((a, b) => a - b));
  assert.equal(await preview.isVisible(), false, 'An empty selection does not display unselected people');
  assert.equal(await page.locator('[name="base_person"]').inputValue(), '1', 'Your selected person is the initial origin');

  assert.deepEqual(await picked(), [], 'The initial base person is not automatically shared');
  const password = page.locator('[name="share_password"]');
  const passwordHint = page.locator('[data-sharing-password-hint]');
  const passwordLength = page.locator('[data-sharing-password-length]');
  assert.equal(await password.getAttribute('type'), 'text', 'A shared password is readable when entering it');
  assert.equal(await passwordLength.isVisible(), false, 'A blank field has guidance without a length bar');
  await password.fill('A1!');
  assert.equal(await passwordHint.textContent(), 'Short — try several unrelated words (15+ characters).', 'Numbers and symbols do not replace length');
  await password.fill('other family phrase');
  assert.equal(await password.evaluate(input => input.validity.customError), true, 'A password used by another view is rejected before submission');
  assert.equal(await password.evaluate(input => input.validationMessage), 'This password is already used by another shared view. Choose a different password.');
  await password.fill('orchard river lantern');
  assert.equal(await passwordHint.textContent(), 'Good length — prefer several unrelated words.', 'A long passphrase needs no numbers or symbols');
  assert.equal(await passwordLength.evaluate(progress => progress.value), 21);
  await page.getByRole('button', {name:'Hide password', exact:true}).click();
  assert.equal(await password.getAttribute('type'), 'password');
  assert.equal(await password.inputValue(), 'orchard river lantern', 'Hiding the password preserves its exact value');
  await page.getByRole('button', {name:'Show password', exact:true}).click();
  assert.equal(await password.getAttribute('type'), 'text');
  await password.fill('');
  assert.equal(await passwordLength.isVisible(), false);

  await page.locator('form').evaluate(form => form.addEventListener('submit', event => {
   window.sharingSubmitPrevented = event.defaultPrevented;
   event.preventDefault();
  }));
  await page.locator('button[type="submit"]').click();
  assert.equal(await page.locator('[name="share_password"]').evaluate(input => input.validity.valueMissing), true, 'A new share requires a password before submitting');
  await page.locator('[name="share_password"]').fill('fixture-password');
  await page.locator('button[type="submit"]').click();
  assert.equal(await page.evaluate(() => window.sharingSubmitPrevented), true, 'An empty person selection is blocked before navigation');
  assert.equal(await page.locator('[data-sharing-status]').textContent(), 'Select at least one person to share.');
  await box(1).check();
  assert.equal(await page.locator('[data-sharing-status]').textContent(), '', 'Selecting a person clears the validation message');
  assert.equal(await page.locator('[data-sharing-count]').textContent(), '1 person selected to share');
  await page.locator('button[type="submit"]').click();
  assert.equal(await page.evaluate(() => window.sharingSubmitPrevented), false, 'A password and checked person allow saving');
  await box(1).uncheck();

  await page.locator('[name="base_person"]').selectOption('6'); await settled();
  assert.deepEqual(await picked(), [], 'Navigating to a new base keeps an empty selection empty');
  assert.equal(await page.locator('[data-sharing-outline] input').first().inputValue(), '6', 'The selectable tree is rooted at the chosen base');
  assert.equal(await box(6).isChecked(), false, 'The newly positioned base stays unchecked');
  await page.locator('[name="base_person"]').selectOption('1'); await settled();
  for (const id of [1, 2, 3, 4, 5, 6]) { await box(id).check(); }
  assert.deepEqual(await previewPeople(), [1, 2, 3, 4, 5, 6], 'The preview renders the selected family, including side branches');
  await preview.locator('[data-tree-toggle-tools]').click();
  await preview.locator('[data-tree-search]').selectOption('6');
  assert.equal(new URL(page.url()).pathname, '/sharing/new', 'Exploring the preview keeps unsaved sharing changes on the page');
  assert.deepEqual(await picked(), [1, 2, 3, 4, 5, 6], 'Preview navigation is read-only');
  await box(6).uncheck();
  assert.deepEqual(await previewPeople(), [1, 2, 3, 4, 5], 'Unchecked people are removed from the rendered tree');
  assert.equal(await preview.locator('[data-tree-explorer]').evaluate(explorer => {
   const viewport = explorer.querySelector('.familypedia-explorer__viewport').getBoundingClientRect();
   return Array.from(explorer.querySelectorAll('.familypedia-explorer__card')).every(card => {
    const bounds = card.getBoundingClientRect();
    return bounds.left >= viewport.left && bounds.right <= viewport.right && bounds.top >= viewport.top && bounds.bottom <= viewport.bottom;
   });
  }), true, 'The initial preview fits the selected family without cropping its cards');
  assert.deepEqual(await preview.locator('[data-tree-search] option').evaluateAll(options => options.filter(option => option.value).map(option => Number(option.value)).sort((a, b) => a - b)), [1, 2, 3, 4, 5], 'Preview search contains selected people only');
  assert.equal(await page.locator('[data-sharing-count]').textContent(), '5 people selected to share');
  await box(3).uncheck();
  assert.deepEqual(await picked(), [1, 2, 4, 5], 'Checkboxes adjust individual people without traversing downwards');
  assert.deepEqual(await previewPeople(), [1, 2, 4, 5], 'Individual checkbox edits update the preview immediately');
  await box(1).click();
  assert.deepEqual(await picked(), [2, 4, 5], 'Single-person toggles affect only that checkbox');
  await page.locator('[data-sharing-undo]').click();
  await page.locator('[name="base_person"]').selectOption('6'); await settled();
  assert.deepEqual(await picked(), [1, 2, 4, 5], 'An unchecked base does not change existing selections');
  assert.equal(await box(6).isChecked(), false);
  assert.equal(await page.locator('[data-sharing-outline] input').first().inputValue(), '6');
  await page.locator('[name="base_person"]').selectOption('3'); await settled();
  assert.deepEqual(await picked(), [1, 2, 4, 5], 'A second navigation preserves the same checked people');
  assert.equal(await page.locator('[data-sharing-outline] input').first().inputValue(), '3', 'Changing the base reroots the selectable tree at that person');
  assert.equal(await page.locator('form').evaluate(form => new FormData(form).get('base_person')), '3', 'The navigation origin is submitted separately from the checked IDs');
  await box(3).check(); await box(6).check();
  assert.equal(await preview.locator('[data-tree-explorer]').getAttribute('data-root'), '3', 'The preview uses the base when it is included');
  // Branch actions, filtering, and collapsing must preserve the submitted scope.
  const row = id => page.locator(`[data-sharing-row][data-person-id="${id}"]`).first();
  const undo = page.locator('[data-sharing-undo]');
  const only = page.locator('[data-sharing-only]');
  const filter = page.locator('[data-sharing-filter]');
  const branchAction = async (id, mode, operation) => {
   const menu = row(id).locator('[data-sharing-menu]');
   await menu.locator('summary').click();
   await menu.locator(`[data-sharing-branch="${mode}"][data-sharing-operation="${operation}"]`).click();
   await settled();
  };
  await only.check();
  assert.equal(await page.locator('[data-sharing-branch]:visible').count(), 0, 'Row actions stay inside the compact menu');
  assert.equal(await page.locator('[data-sharing-row]:visible').evaluateAll(rows => rows.every(node => {
   const input = node.querySelector('input[name="people[]"]'); return input && input.checked;
  })), true, 'Selected-only never shows reference rows without checkboxes');
  for (const id of [2, 4, 5, 6]) { await box(id).uncheck(); }
  assert.deepEqual(await picked(), [1, 3]);
  await only.uncheck();
  await branchAction(1, 'parents', 'remove');
  assert.deepEqual(await picked(), [3], 'Removing a partially selected branch never adds unchecked ancestors');
  await undo.click();
  await branchAction(1, 'parents', 'add');
  assert.deepEqual(await picked(), [1, 2, 3, 5], 'Parent-tree actions select ancestors only');
  await branchAction(1, 'parents', 'add');
  assert.deepEqual(await picked(), [1, 2, 3, 5], 'Adding an already selected branch keeps it selected');
  await branchAction(1, 'parents', 'remove');
  assert.deepEqual(await picked(), [3], 'Removing parents leaves children selected');
  await undo.click();
  await undo.click();
  assert.deepEqual(await picked(), [1, 3], 'Undo restores the exact scope before parent selection');
  await box(3).uncheck();
  await branchAction(1, 'parents', 'add');
  assert.deepEqual(await picked(), [1, 2, 5], 'Adding parents never implicitly adds the child used as the base person');
  await undo.click(); await undo.click();
  await branchAction(1, 'children', 'add');
  assert.deepEqual(await picked(), [1, 3, 4], 'Child-tree actions select descendants only');
  await branchAction(1, 'children', 'remove');
  assert.deepEqual(await picked(), [], 'Removing a child branch clears its people');
  assert.equal(await preview.isVisible(), false, 'An empty tree hides the old preview');
  await undo.click();
  await undo.click();
  assert.deepEqual(await picked(), [1, 3]);
  await row(3).locator('[data-sharing-collapse]').click();
  assert.equal(await box(1).isVisible(), false, 'A branch collapses like a thread');
  assert.deepEqual(await picked(), [1, 3], 'Collapsed people remain included when saving');
  await filter.fill('Synthetic Person 5');
  assert.equal(await box(5).isVisible(), true, 'Filtering reveals matches inside collapsed branches');
  assert.deepEqual(await picked(), [1, 3], 'Filtering never changes sharing');
  await filter.fill('');
  assert.equal(await box(1).isVisible(), false, 'Clearing the filter restores collapsed branches');
  await row(3).locator('[data-sharing-collapse]').click();
  await only.check();
  assert.equal(await box(5).isVisible(), false, 'Selected-only hides unchecked people');
  assert.deepEqual(await picked(), [1, 3], 'Selected-only preserves the complete submitted selection');
  assert.deepEqual(await previewPeople(), [1, 3], 'Filtering and collapsing do not remove shared people from the preview');
  await filter.fill('Nobody matches');
  assert.equal(await page.locator('[data-sharing-empty]').isVisible(), true);
  assert.deepEqual(await picked(), [1, 3]);
  await filter.fill('');
  await page.locator('[name="base_person"]').selectOption('1'); await settled();
  await undo.click();
  assert.equal(await page.locator('[name="base_person"]').inputValue(), '3', 'Undo restores the previous origin after changing base');
  assert.deepEqual(await picked(), [1, 3], 'Undo restores manual selections after rerooting the selector');
  assert.deepEqual(await previewPeople(), [1, 3], 'Undo restores the preview together with the selection');
  await page.goto(url + '/sharing');
  assert.deepEqual(await page.locator('tbody tr').evaluateAll(rows => rows.map(row => row.dataset.sharingKey)), ['demo', 'other'], 'Sharing opens as a table of saved views');
  assert.equal(await page.locator('tbody tr').first().getByRole('link', {name:'Open shared view', exact:true}).getAttribute('href'), 'https://example.org/familypedia/', 'Every shared view uses the normal Familypedia address');
  for (const width of [320, 390, 1280]) {
   await page.setViewportSize({width, height:900});
   assert.equal(await page.locator('.familypedia-sharing-table-wrap').evaluate(node => node.scrollWidth <= node.clientWidth + 1), true, `Shared views fit without horizontal scrolling at ${width}px`);
   assert.equal(await page.locator('[data-sharing-copy="demo"]').evaluate(node => { const bounds = node.getBoundingClientRect(); return bounds.left >= 0 && bounds.right <= innerWidth; }), true, `Copy password is on screen at ${width}px`);
  }

  const copyRequests = [];
  const recordCopyRequest = request => { if (request.method() === 'POST' && new URL(request.url()).pathname === '/sharing') { copyRequests.push(request.url()); } };
  page.on('request', recordCopyRequest);
  await page.context().grantPermissions(['clipboard-read', 'clipboard-write'], {origin:url});
  await page.locator('[data-sharing-copy="demo"]').click();
  await page.waitForFunction(() => document.querySelector('[data-sharing-copy="demo"]').textContent === 'Copied');
  assert.equal(await page.evaluate(() => navigator.clipboard.readText()), 'orchard river lantern', 'Copy password copies the current share password');
  assert.deepEqual(copyRequests, [], 'Copying is local and needs no extra server request');
  page.off('request', recordCopyRequest);
  assert.equal(await page.getByRole('link', {name:'Edit', exact:true}).count(), 0, 'The view name already links to editing');

  await page.locator('[name="q"]').fill('Synthetic Person 1');
  await page.getByRole('button', {name:'Search', exact:true}).click();
  await page.waitForURL(/\/sharing\?q=/);
  assert.deepEqual(await page.locator('tbody tr').evaluateAll(rows => rows.map(row => row.dataset.sharingKey)), ['demo'], 'Person search ignores another share with the same base but different checked people');
  assert.equal(await page.getByRole('link', {name:'First family', exact:true}).getAttribute('href'), 'https://example.org/familypedia/sharing/demo/edit/');
  await page.locator('[name="q"]').fill('Nobody in this family');
  await page.getByRole('button', {name:'Search', exact:true}).click();
  await page.waitForURL(/Nobody/);
  assert.equal(await page.getByRole('status').textContent(), 'No shared views contain a matching person.');
  await page.goto(url + '/sharing/demo/edit');
  assert.equal(await page.locator('[name="share_password"]').inputValue(), 'orchard river lantern', 'The edit form displays the saved share password');
  assert.equal(await page.locator('[name="share_password"]').getAttribute('type'), 'text');
  assert.deepEqual(await picked(), [1, 3], 'Editing loads the saved checkbox selection');
  await page.locator('[name="share_password"]').fill('');
  await box(1).uncheck(); await box(3).uncheck();
  await page.locator('form').evaluate(form => form.addEventListener('submit', event => {
   window.sharingDelete = {name:event.submitter.name, prevented:event.defaultPrevented};
   event.preventDefault();
  }));
  await page.getByRole('button', {name:'Delete shared view', exact:true}).click();
  assert.deepEqual(await page.evaluate(() => window.sharingDelete), {name:'delete_share', prevented:false}, 'Deleting a view bypasses password and selection validation');

  assert.deepEqual(errors, []);
 } finally {
  if (browser) { await browser.close(); }
  server.kill();
 }
});
