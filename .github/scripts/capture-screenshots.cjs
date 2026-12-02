const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

(async () => {
  const out = path.resolve('wordpress.org-assets');
  fs.mkdirSync(out, { recursive: true });
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 1 });

  try {
    await page.goto('http://127.0.0.1:8080/wp-login.php', { waitUntil: 'domcontentloaded' });
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'uaam-screenshot-password');
    await page.click('#wp-submit');
    await page.waitForURL('**/wp-admin/**');

    const settings = 'http://127.0.0.1:8080/wp-admin/options-general.php?page=ua-admin-menu';
    await page.goto(settings, { waitUntil: 'networkidle' });
    await page.locator('#uaam-root').waitFor();
    await page.screenshot({ path: path.join(out, 'screenshot-1.png'), fullPage: true });

    const contentGroup = page.locator('#uaam-root > li[data-id="group-content"]');
    const toggle = contentGroup.locator('.uaam-row .uaam-toggle');
    if (await toggle.count()) await toggle.first().click();
    await page.waitForTimeout(250);
    await page.screenshot({ path: path.join(out, 'screenshot-2.png'), fullPage: true });

    page.once('dialog', dialog => dialog.accept('Quick Links'));
    await page.click('#uaam-add-group');
    await page.waitForTimeout(250);
    await page.screenshot({ path: path.join(out, 'screenshot-3.png'), fullPage: true });

    await page.goto(settings, { waitUntil: 'networkidle' });
    await page.locator('.uaam-live-setting form button').click();
    await page.waitForLoadState('networkidle');
    await page.goto('http://127.0.0.1:8080/wp-admin/index.php', { waitUntil: 'networkidle' });
    await page.locator('#uaam-live-bar').waitFor({ timeout: 10000 });
    await page.screenshot({ path: path.join(out, 'screenshot-4.png'), fullPage: true });

    page.once('dialog', dialog => dialog.accept('Live Test Group'));
    await page.locator('#uaam-live-bar button[title="Create group"]').click();
    const liveTestGroup = page.locator('#adminmenu .uaam-custom-group').filter({ hasText: 'Live Test Group' });
    await liveTestGroup.waitFor();
    await page.locator('#uaam-live-undo').click();
    await page.waitForFunction(() => !Array.from(document.querySelectorAll('#adminmenu .uaam-custom-group')).some(node => node.textContent.includes('Live Test Group')));
    await page.locator('#uaam-live-redo').click();
    await liveTestGroup.waitFor();

    const liveGroup = page.locator('#adminmenu .uaam-custom-group > a').first();
    if (await liveGroup.count()) await liveGroup.click();
    const liveGroupItem = page.locator('#adminmenu .uaam-custom-group').filter({ hasText: 'Live Test Group' });
    const liveGroupSubmenu = liveGroupItem.locator(':scope > ul.wp-submenu');
    const postsHandle = page.locator('#adminmenu li#menu-posts > a .uaam-live-handle');
    await postsHandle.waitFor();
    await postsHandle.dragTo(liveGroupSubmenu, {
      sourcePosition: { x: 8, y: 8 },
      targetPosition: { x: 70, y: 38 }
    });
    await page.waitForFunction(() => {
      const group = Array.from(document.querySelectorAll('#adminmenu .uaam-custom-group')).find(node => node.textContent.includes('Live Test Group'));
      return !!(group && group.querySelector(':scope > ul.wp-submenu > li#menu-posts'));
    });
    await page.waitForTimeout(250);
    await page.screenshot({ path: path.join(out, 'screenshot-5.png'), fullPage: true });

    const liveSaveResponsePromise = page.waitForResponse(response =>
      response.url().includes('admin-ajax.php') &&
      (response.request().postData() || '').includes('uaam_save_layout')
    );
    await page.locator('#uaam-live-bar button.button-primary').click();
    const liveSaveResponse = await liveSaveResponsePromise;
    assert.equal(liveSaveResponse.status(), 200, 'live sidebar Save request succeeds');
    const liveSaveJson = await liveSaveResponse.json();
    assert.equal(liveSaveJson.success, true, 'live sidebar Save persists the menu');
    await page.waitForFunction(() => document.querySelector('#uaam-live-bar button.button-primary')?.textContent.trim() === 'Menu saved');
    await page.reload({ waitUntil: 'networkidle' });
    const restoredLiveGroup = page.locator('#adminmenu .uaam-custom-group').filter({ hasText: 'Live Test Group' });
    await restoredLiveGroup.waitFor();
    await restoredLiveGroup.locator(':scope > ul.wp-submenu > li#menu-posts').waitFor();

    await page.goto(settings, { waitUntil: 'networkidle' });
    await page.locator('.uaam-live-setting form button').click();
    await page.waitForLoadState('networkidle');
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(settings, { waitUntil: 'networkidle' });
    await page.locator('#uaam-root').waitFor();
    await page.screenshot({ path: path.join(out, 'screenshot-6.png'), fullPage: true });
  } finally {
    await browser.close();
  }
})();
