/** Exercise stale password forms in a real browser, using the form's public markup contract. */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');

test('sharing forms block password entry and submission once the page expires', { timeout: 15000 }, async () => {
 const browser = await chromium.launch({ headless: true });
 try {
  const page = await browser.newPage();
  for (const alreadyExpired of [true, false]) {
   const expires = Math.floor(Date.now() / 1000) + (alreadyExpired ? -1 : 2);
   await page.setContent(`<form data-sharing-access data-sharing-expires="${expires}" action="/familypedia/" method="post">
    <p data-sharing-expired role="alert" hidden>This page has expired. <a href="/familypedia/">Reload this page to enter your password.</a></p>
    <input type="password" name="familypedia_share_password" required>
    <button type="submit">Open Familypedia</button>
   </form>`);
   await page.addScriptTag({ path: path.resolve(__dirname, '../assets/sharing-access.js') });
   if (!alreadyExpired) {
    assert.equal(await page.locator('input').isEnabled(), true);
    assert.equal(await page.locator('[role="alert"]').isVisible(), false);
    await page.locator('input').fill('fixture password');
    await page.waitForFunction(() => document.querySelector('input').disabled);
   }
   assert.equal(await page.locator('input').isDisabled(), true);
   assert.equal(await page.locator('button').isDisabled(), true);
   assert.equal(await page.locator('[role="alert"]').isVisible(), true);
   assert.equal(await page.locator('[role="alert"] a').getAttribute('href'), '/familypedia/');
   assert.equal(await page.locator('form').evaluate(form => form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))), false);
  }
 } finally {
  await browser.close();
 }
});
