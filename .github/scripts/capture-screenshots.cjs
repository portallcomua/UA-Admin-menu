const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

(async () => {
  const out = path.resolve('wordpress.org-assets');
  fs.mkdirSync(out, { recursive: true });
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 1 });
  const browserPageErrors = [];
  page.on('pageerror', error => {
    browserPageErrors.push(error.stack || error.message);
    console.log('UAAM browser page error:', error.stack || error.message);
  });
  page.on('console', message => {
    if (message.type() === 'error') console.log('UAAM browser console error:', message.text());
  });

  try {
    await page.goto('http://127.0.0.1:8080/wp-login.php', { waitUntil: 'domcontentloaded' });
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'uaam-screenshot-password');
    await page.click('#wp-submit');
    await page.waitForURL('**/wp-admin/**');

    const settings = 'http://127.0.0.1:8080/wp-admin/options-general.php?page=ua-admin-menu';
    await page.goto(settings, { waitUntil: 'networkidle' });
    await page.locator('#uaam-root').waitFor();
    await page.locator('#uaam-root .uaam-hide-toggle').first().waitFor();
    assert.ok(await page.locator('#uaam-root .uaam-hide-toggle').first().isVisible(), 'the explicit Do not display switch is visible in the editor screenshot');
    await page.screenshot({ path: path.join(out, 'screenshot-1.png'), fullPage: true });

    const contentGroup = page.locator('#uaam-root > li[data-id="group-content"]');
    const toggle = contentGroup.locator('.uaam-row .uaam-toggle');
    if (await toggle.count()) await toggle.first().click();
    await page.waitForTimeout(250);
    await page.screenshot({ path: path.join(out, 'screenshot-2.png'), fullPage: true });

    page.once('dialog', dialog => dialog.accept('Quick Links'));
    await page.click('#uaam-add-group');
    const quickLinks = page.locator('#uaam-root li.uaam-sort-item[data-type="group"]').filter({ hasText: 'Quick Links' });
    await quickLinks.waitFor();
    await page.waitForTimeout(250);
    await page.screenshot({ path: path.join(out, 'screenshot-3.png'), fullPage: true });
    await page.locator('#uaam-undo').click();
    await page.waitForFunction(() => !Array.from(document.querySelectorAll('#uaam-root li.uaam-sort-item[data-type="group"]')).some(node => node.textContent.includes('Quick Links')));
    await page.locator('#uaam-redo').click();
    await quickLinks.waitFor();

    // Save a hidden submenu entry before enabling live mode. Live sidebar Save
    // must preserve this hidden entry in its original nested location.
    const contentGroupToggle = page.locator('#uaam-root > li[data-id="group-content"] > .uaam-row .uaam-toggle');
    if (await contentGroupToggle.count() && await contentGroupToggle.getAttribute('aria-expanded') === 'false') await contentGroupToggle.click();
    const postsToggle = page.locator('#uaam-root li[data-id="menu-posts"] > .uaam-row .uaam-toggle').first();
    if (await postsToggle.count() && await postsToggle.getAttribute('aria-expanded') === 'false') await postsToggle.click();
    const hiddenPostNew = page.locator('#uaam-root li[data-id="menu-posts"] > ul.uaam-sort-list > li[data-id="post-new.php"]');
    await hiddenPostNew.waitFor();
    await hiddenPostNew.locator(':scope > .uaam-row > .uaam-delete').click();
    const editorSaveResponse = page.waitForResponse(response =>
      response.url().includes('admin-ajax.php') &&
      (response.request().postData() || '').includes('uaam_save_layout')
    );
    await page.locator('#uaam-save').click();
    assert.equal((await editorSaveResponse).status(), 200, 'editor Save persists hidden submenu item');
    await page.waitForNavigation({ waitUntil: 'networkidle' });

    await page.goto(settings, { waitUntil: 'networkidle' });
    const liveToggleResponse = page.waitForResponse(response => {
      const requestUrl = new URL(response.url());
      return response.request().method() === 'POST' && requestUrl.pathname.endsWith('/wp-admin/admin-post.php');
    });
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.locator('.uaam-live-setting form button').click()
    ]);
    const toggleResponse = await liveToggleResponse;
    console.log('UAAM live toggle response:', toggleResponse.status(), toggleResponse.url());
    await page.goto('http://127.0.0.1:8080/wp-admin/index.php', { waitUntil: 'networkidle' });
    const liveState = await page.evaluate(() => ({
      config: window.UAAM_REORDER ? { dragMode: window.UAAM_REORDER.dragMode, layoutCount: (window.UAAM_REORDER.layout || []).length } : null,
      sortable: !!(window.jQuery && window.jQuery.fn.sortable),
      menu: !!document.getElementById('adminmenu'),
      requiredMenuItems: ['menu-dashboard','menu-posts','menu-media','menu-pages','menu-comments'].map(id => ({ id, present: !!document.querySelector('#adminmenu li#' + id) })),
      bar: !!document.getElementById('uaam-live-bar'),
      errors: Array.from(document.querySelectorAll('script')).filter(script => script.src.includes('ua-admin-menu')).map(script => script.src)
    }));
    console.log('UAAM live sidebar state:', JSON.stringify(liveState));
    await page.locator('#uaam-live-bar').waitFor({ timeout: 10000 });
    const missingMenuItems = liveState.requiredMenuItems.filter(item => !item.present);
    if (missingMenuItems.length) throw new Error('Live menu is missing expected WordPress entries: ' + JSON.stringify(missingMenuItems));
    assert.equal(await page.locator('#adminmenu a[href="post-new.php"]').count(), 0, 'hidden nested submenu item is removed from the real sidebar');
    await page.screenshot({ path: path.join(out, 'screenshot-4.png'), fullPage: true });

    page.once('dialog', dialog => dialog.accept('My Plugins'));
    await page.locator('#uaam-live-bar button[title="Create group"]').click();
    const liveTestGroup = page.locator('#adminmenu .uaam-custom-group').filter({ hasText: 'My Plugins' });
    await liveTestGroup.waitFor();
    await page.locator('#uaam-live-undo').click();
    await page.waitForFunction(() => !Array.from(document.querySelectorAll('#adminmenu .uaam-custom-group')).some(node => node.textContent.includes('My Plugins')));
    await page.locator('#uaam-live-redo').click();
    await liveTestGroup.waitFor();

    const liveGroupItem = page.locator('#adminmenu .uaam-custom-group').filter({ hasText: 'My Plugins' });
    const liveGroup = liveGroupItem.locator(':scope > a');
    const liveGroupSubmenu = liveGroupItem.locator(':scope > ul.wp-submenu');
    const liveContentGroup = page.locator('#adminmenu .uaam-custom-group').filter({ hasText: 'Content' });
    if (!(await liveContentGroup.evaluate(element => element.classList.contains('wp-menu-open')))) {
      await liveContentGroup.locator(':scope > a').click();
    }
    const pluginHandle = page.locator('#adminmenu li#toplevel_page_uaam-screenshot-plugin > a .uaam-live-handle');
    await pluginHandle.waitFor();
    await page.setViewportSize({ width: 1440, height: 1600 });
    await page.locator('#adminmenuwrap').evaluate(element => { element.scrollTop = 0; });
    await page.waitForTimeout(150);

    // Move the new group to the top of the real WordPress menu first. This
    // verifies live group reordering and keeps its empty drop zone visible.
    const liveGroupHandle = liveGroupItem.locator(':scope > a .uaam-live-handle');
    const dashboardAnchor = page.locator('#adminmenu li#menu-dashboard > a');
    const groupHandleBox = await liveGroupHandle.boundingBox();
    const dashboardBox = await dashboardAnchor.boundingBox();
    if (!groupHandleBox || !dashboardBox) throw new Error('Live group reorder source/target is not visible');
    await page.evaluate(() => {
      window.__uaamGroupSortEvents = [];
      window.jQuery('#adminmenu').on('sortstart.uaamgrouptest sortstop.uaamgrouptest', event => window.__uaamGroupSortEvents.push(event.type));
    });
    await page.mouse.move(groupHandleBox.x + groupHandleBox.width / 2, groupHandleBox.y + groupHandleBox.height / 2);
    await page.mouse.down();
    await page.mouse.move(groupHandleBox.x + groupHandleBox.width / 2 + 8, groupHandleBox.y + groupHandleBox.height / 2 + 8, { steps: 6 });
    await page.mouse.move(dashboardBox.x + 35, dashboardBox.y + 3, { steps: 30 });
    await page.mouse.up();
    const groupSortDiagnostics = await page.evaluate(() => ({
      events: window.__uaamGroupSortEvents || [],
      rootChildren: Array.from(document.querySelectorAll('#adminmenu > li')).slice(0, 5).map(node => ({ id: node.id, label: node.textContent.trim().slice(0, 50), classes: node.className }))
    }));
    console.log('UAAM live group reorder diagnostics:', JSON.stringify(groupSortDiagnostics));
    await page.waitForFunction(() => {
      const first = document.querySelector('#adminmenu > li');
      return !!(first && first.classList.contains('uaam-custom-group') && first.textContent.includes('My Plugins'));
    });
    if (!groupSortDiagnostics.events.includes('sortstop')) throw new Error('Live sidebar group reorder did not finish: ' + JSON.stringify(groupSortDiagnostics));

    const liveSourceBox = await pluginHandle.boundingBox();
    const liveTargetBox = await liveGroupSubmenu.boundingBox();
    if (!liveSourceBox || !liveTargetBox) throw new Error('Live sidebar drag source/target is not visible');
    const pointerDiagnostics = await page.evaluate(({ sx, sy }) => {
      const hit = document.elementFromPoint(sx, sy);
      const root = document.querySelector('#adminmenu');
      const pluginItem = document.querySelector('#toplevel_page_uaam-screenshot-plugin');
      const pluginAnchor = pluginItem && pluginItem.querySelector(':scope > a');
      const pluginHandle = pluginAnchor && pluginAnchor.querySelector('.uaam-live-handle');
      const target = Array.from(document.querySelectorAll('#adminmenu .uaam-custom-group')).find(node => node.textContent.includes('My Plugins'))?.querySelector(':scope > ul.wp-submenu');
      const rootSortable = !!(window.jQuery && window.jQuery(root).data('ui-sortable'));
      const rect = element => element ? element.getBoundingClientRect().toJSON() : null;
      return {
        viewport: { width: window.innerWidth, height: window.innerHeight },
        source: { x: sx, y: sy, hit: hit ? hit.outerHTML.slice(0, 220) : null, item: rect(pluginItem), anchor: rect(pluginAnchor), handle: rect(pluginHandle), parent: pluginItem && pluginItem.parentElement ? pluginItem.parentElement.id + ':' + pluginItem.parentElement.className : '' },
        rootSortable: rootSortable,
        rootDisabled: rootSortable ? !!window.jQuery(root).sortable('option', 'disabled') : null,
        targetSortable: !!(window.jQuery && target && window.jQuery(target).data('ui-sortable'))
      };
    }, { sx: liveSourceBox.x + liveSourceBox.width / 2, sy: liveSourceBox.y + liveSourceBox.height / 2 });
    console.log('UAAM live drag pointer diagnostics:', JSON.stringify(pointerDiagnostics));
    await page.evaluate(() => {
      window.__uaamLiveSortEvents = [];
      window.jQuery('#adminmenu, #adminmenu .wp-submenu').on('sortstart.uaamtest sortupdate.uaamtest sortstop.uaamtest sortreceive.uaamtest', event => window.__uaamLiveSortEvents.push(event.type));
    });
    await page.mouse.move(liveSourceBox.x + liveSourceBox.width / 2, liveSourceBox.y + liveSourceBox.height / 2);
    await page.mouse.down();
    await page.mouse.move(liveSourceBox.x + liveSourceBox.width / 2 + 10, liveSourceBox.y + liveSourceBox.height / 2 + 10, { steps: 8 });
    await page.mouse.move(liveTargetBox.x + liveTargetBox.width / 2, liveTargetBox.y + liveTargetBox.height - 8, { steps: 30 });
    await page.mouse.up();
    const liveDragDiagnostics = await page.evaluate(() => {
      const group = Array.from(document.querySelectorAll('#adminmenu .uaam-custom-group')).find(node => node.textContent.includes('My Plugins'));
      const pluginItem = document.querySelector('#toplevel_page_uaam-screenshot-plugin');
      return {
        events: window.__uaamLiveSortEvents || [],
        groupChildren: group ? Array.from(group.querySelectorAll(':scope > ul.wp-submenu > li')).map(node => node.id) : [],
        pluginParent: pluginItem && pluginItem.parentElement ? pluginItem.parentElement.className : '',
        targetRect: group ? group.querySelector(':scope > ul.wp-submenu').getBoundingClientRect().toJSON() : null
      };
    });
    console.log('UAAM live sidebar drag diagnostics:', JSON.stringify(liveDragDiagnostics));
    await page.waitForFunction(() => {
      const group = Array.from(document.querySelectorAll('#adminmenu .uaam-custom-group')).find(node => node.textContent.includes('My Plugins'));
      return !!(group && group.querySelector(':scope > ul.wp-submenu > li#toplevel_page_uaam-screenshot-plugin'));
    });
    if (!liveDragDiagnostics.events.includes('sortstop')) throw new Error('Live sidebar sortable did not finish the drag: ' + JSON.stringify(liveDragDiagnostics));
    if (await liveGroup.count()) await liveGroup.click();
    await page.setViewportSize({ width: 1440, height: 1000 });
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
    const restoredLiveGroup = page.locator('#adminmenu .uaam-custom-group').filter({ hasText: 'My Plugins' });
    await restoredLiveGroup.waitFor();
    await restoredLiveGroup.locator(':scope > ul.wp-submenu > li#toplevel_page_uaam-screenshot-plugin').waitFor();
    const preservedHiddenSubmenu = await page.evaluate(() => {
      const find = (nodes, id) => {
        for (const node of (nodes || [])) {
          if (node.id === id) return node;
          const nested = find(node.children || [], id);
          if (nested) return nested;
        }
        return null;
      };
      const posts = find(window.UAAM_REORDER?.layout || [], 'menu-posts');
      const postNew = find(posts?.children || [], 'post-new.php');
      return !!(postNew && Number(postNew.hidden) === 1);
    });
    assert.equal(preservedHiddenSubmenu, true, 'live Save preserves a hidden submenu item under its original parent');

    await page.goto(settings, { waitUntil: 'networkidle' });
    const liveDisableResponse = page.waitForResponse(response => {
      const requestUrl = new URL(response.url());
      return response.request().method() === 'POST' && requestUrl.pathname.endsWith('/wp-admin/admin-post.php');
    });
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.locator('.uaam-live-setting form button').click()
    ]);
    await liveDisableResponse;
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(settings, { waitUntil: 'networkidle' });
    await page.locator('#uaam-root').waitFor();
    await page.screenshot({ path: path.join(out, 'screenshot-6.png'), fullPage: true });
    assert.deepEqual(browserPageErrors, [], 'WordPress admin pages initialize without JavaScript runtime errors');
  } finally {
    await browser.close();
  }
})();
