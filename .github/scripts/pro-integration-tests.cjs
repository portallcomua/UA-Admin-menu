const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright');

const BASE = 'http://127.0.0.1:8080';
const SETTINGS = BASE + '/wp-admin/options-general.php?page=ua-admin-menu';
const MAIN_PLUGIN = fs.readFileSync('ua-admin-menu.php', 'utf8');
const EXPECTED_VERSION = (MAIN_PLUGIN.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
assert.ok(EXPECTED_VERSION, 'plugin header exposes a version for the updater test');
const VERSION_PARTS = EXPECTED_VERSION.split('.').map(Number);
VERSION_PARTS[2] = (VERSION_PARTS[2] || 0) + 1;
const EXPECTED_UPDATE_VERSION = VERSION_PARTS.join('.');

async function login(browser, username, password) {
  const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
  const page = await context.newPage();
  await page.goto(BASE + '/wp-login.php', { waitUntil: 'domcontentloaded' });
  await page.fill('#user_login', username);
  await page.fill('#user_pass', password);
  await page.click('#wp-submit');
  await page.waitForURL('**/wp-admin/**');
  return { context, page };
}

async function state(page) {
  return page.evaluate(async () => {
    const response = await fetch(window.UAAM.ajax + '?action=uaam_test_state', { credentials: 'same-origin' });
    const json = await response.json();
    if (!json.success) throw new Error('Could not read PRO test state');
    return json.data;
  });
}

function containsLabel(nodes, label) {
  return (nodes || []).some(node => node.label === label || containsLabel(node.children || [], label));
}

function findNode(nodes, id) {
  for (const node of nodes || []) {
    if (node.id === id) return node;
    const found = findNode(node.children || [], id);
    if (found) return found;
  }
  return null;
}

(async () => {
  const browser = await chromium.launch({ headless: true });
  let admin, editor, secondAdmin;
  try {
    // Role-based menu layout, per-user visibility and custom links.
    editor = await login(browser, 'editoruser', 'uaam-test-password');
    await editor.page.goto(BASE + '/wp-admin/index.php', { waitUntil: 'networkidle' });
    await editor.page.locator('#adminmenu .uaam-custom-group .wp-menu-name').filter({ hasText: 'Editor Workspace' }).waitFor();
    const groupAnchor = editor.page.locator('#adminmenu .uaam-custom-group > a').filter({ hasText: 'Editor Workspace' });
    assert.equal(await groupAnchor.getAttribute('href'), '#', 'custom group is a non-destination heading');
    const editorDashboardUrl = new URL(editor.page.url());
    await groupAnchor.click();
    const afterGroupClick = new URL(editor.page.url());
    assert.equal(afterGroupClick.pathname + afterGroupClick.search, editorDashboardUrl.pathname + editorDashboardUrl.search, 'clicking a group does not navigate away from the dashboard');
    assert.equal(await editor.page.locator('#adminmenu a[href*="upload.php"]').count(), 0, 'role rule hides Media for editors');
    assert.equal(await editor.page.locator('#adminmenu a[href*="edit-comments.php"]').count(), 0, 'user-specific visibility hides Comments');
    const customLink = editor.page.locator('#adminmenu a[href*="uaam-custom-test-docs"]');
    await customLink.waitFor();
    assert.equal(await customLink.getAttribute('target'), '_blank', 'custom link opens in a new tab');
    await editor.context.close();
    editor = null;

    // Role editor, Undo/Redo, Save and template actions.
    admin = await login(browser, 'admin', 'uaam-screenshot-password');
    await admin.page.goto(SETTINGS + '&uaam_edit_role=editor', { waitUntil: 'networkidle' });
    await admin.page.locator('#uaam-edit-role').waitFor();
    assert.equal(await admin.page.locator('#uaam-edit-role').inputValue(), 'editor', 'role editor selector loads the selected role');

    const initialPayboxState = await state(admin.page);
    const paybox = initialPayboxState.paybox_service;
    assert.equal(paybox.name, 'UA Admin Menu PRO', 'central payment service uses the exact PRO product name');
    assert.equal(paybox.price, '$9.99', 'central payment service defaults to the approved lifetime price');
    assert.equal(paybox.payment_mode, 'both', 'Freemius and Privat Konvert are enabled as payment methods');
    assert.equal(Number(paybox.days), 9999, 'the service is configured as lifetime');
    assert.equal(Number(paybox.privat_konvert_term), 9999, 'Privat Konvert uses the lifetime term');
    assert.equal(paybox.privat_konvert_identity, 'domain', 'license identity remains bound to the site domain');
    assert.equal(paybox.privat_konvert_comment, 'email', 'payment comment choice remains independent from license identity');
    assert.equal(paybox.whitelist_domains, 'keep.example.com', 'legacy developer whitelist is removed without deleting other whitelist entries');

    const updater = await admin.page.evaluate(async () => {
      const response = await fetch(window.UAAM.ajax + '?action=uaam_test_updater', { credentials: 'same-origin' });
      return response.json();
    });
    assert.equal(updater.success, true, 'PRO updater can resolve the latest release');
    assert.equal(updater.data.version, EXPECTED_UPDATE_VERSION, 'PRO updater reads a newer release tag');
    assert.equal(updater.data.package, 'https://github.com/portallcomua/UA-Admin-menu/releases/latest/download/ua-admin-menu-pro.zip', 'PRO updater uses the permanent PRO ZIP URL');
    assert.deepEqual(updater.data.requests, ['latest', 'asset'], 'PRO updater avoids the rate-limited GitHub REST API');

    const userSelect = admin.page.locator('select[name="uaam_user_id"]');
    const editorUserValue = await userSelect.locator('option').evaluateAll(options => {
      const option = options.find(item => item.textContent.includes('Editor User'));
      return option ? option.value : '';
    });
    assert.ok(editorUserValue, 'individual-user visibility selector lists the editor account');
    await Promise.all([
      admin.page.waitForNavigation({ waitUntil: 'networkidle' }),
      userSelect.selectOption(editorUserValue)
    ]);
    const userHiddenForm = admin.page.locator('form:has(input[name="action"][value="uaam_pro_save_user_hidden"])');
    await userHiddenForm.locator('input[name="hidden_ids[]"][value="menu-pages"]').check();
    await userHiddenForm.locator('button').click();
    await admin.page.waitForLoadState('networkidle');
    let current = await state(admin.page);
    assert.ok(current.user_hidden[editorUserValue].includes('menu-comments') && current.user_hidden[editorUserValue].includes('menu-pages'), 'individual-user visibility form saves multiple hidden menu entries');

    const addLinkForm = admin.page.locator('form:has(input[name="action"][value="uaam_pro_add_link"])');
    await addLinkForm.locator('input[name="label"]').fill('QA Added Link');
    await addLinkForm.locator('input[name="url"]').fill('https://example.com/qa');
    await addLinkForm.locator('input[name="icon"]').fill('dashicons-admin-links');
    await addLinkForm.locator('input[name="new_tab"]').check();
    await addLinkForm.locator('button').click();
    await admin.page.waitForLoadState('networkidle');
    current = await state(admin.page);
    assert.ok(Object.values(current.custom_links).some(link => link.label === 'QA Added Link' && link.url === 'https://example.com/qa' && link.icon === 'dashicons-admin-links' && Number(link.new_tab) === 1), 'custom link form saves URL, icon and new-tab option');

    editor = await login(browser, 'editoruser', 'uaam-test-password');
    await editor.page.goto(BASE + '/wp-admin/index.php', { waitUntil: 'networkidle' });
    const addedLink = editor.page.locator('#adminmenu a[href*="uaam-custom-"]').filter({ hasText: 'QA Added Link' });
    await addedLink.waitFor();
    assert.equal(await addedLink.getAttribute('target'), '_blank', 'new custom link is visible to the allowed role and opens in a new tab');
    assert.equal(await addedLink.getAttribute('rel'), 'noopener noreferrer', 'new-tab links use safe opener isolation');
    assert.equal(await editor.page.locator('#adminmenu a[href*="post_type=page"]').count(), 0, 'user-specific visibility form hides the additional Pages entry');
    await editor.context.close();
    editor = null;

    await admin.page.goto(SETTINGS + '&uaam_edit_role=editor', { waitUntil: 'networkidle' });
    assert.equal(await admin.page.locator('#uaam-edit-role').inputValue(), 'editor', 'selected role remains available after returning to its editor');

    admin.page.once('dialog', dialog => dialog.accept('QA Role Saved'));
    await admin.page.click('#uaam-add-group');
    const savedGroup = admin.page.locator('#uaam-root .uaam-item-label').filter({ hasText: 'QA Role Saved' });
    await savedGroup.waitFor();
    const savedGroupItem = admin.page.locator('#uaam-root li.uaam-sort-item[data-type="group"]').filter({ hasText: 'QA Role Saved' });
    await savedGroupItem.locator('.uaam-delete').click();
    assert.equal(await savedGroup.count(), 0, 'Delete removes the selected group');
    await admin.page.locator('#uaam-undo').click();
    await savedGroup.waitFor();
    await admin.page.locator('#uaam-redo').click();
    assert.equal(await savedGroup.count(), 0, 'Redo repeats the group deletion');
    await admin.page.locator('#uaam-undo').click();
    await savedGroup.waitFor();

    const savedGroupId = await savedGroupItem.getAttribute('data-id');
    const firstRootId = await admin.page.locator('#uaam-root > li').first().getAttribute('data-id');
    assert.notEqual(firstRootId, savedGroupId, 'new group starts below the existing group');
    const sourceHandle = savedGroupItem.locator(':scope > .uaam-row');
    const targetRow = admin.page.locator('#uaam-root > li[data-id="toplevel_page_uaam-custom-test-docs"] > .uaam-row');
    await admin.page.setViewportSize({ width: 1440, height: 1600 });
    await targetRow.evaluate(element => element.scrollIntoView({ block: 'center', inline: 'nearest' }));
    await admin.page.waitForTimeout(100);
    const sourceBox = await sourceHandle.boundingBox();
    const targetBox = await targetRow.boundingBox();
    assert.ok(sourceBox && targetBox, 'source and target menu rows have visible bounds');
    console.log('UAAM editor drag bounds:', JSON.stringify({ sourceBox, targetBox, viewport: await admin.page.evaluate(() => ({ width: innerWidth, height: innerHeight })) }));
    await admin.page.evaluate(() => {
      window.__uaamSortEvents = [];
      window.jQuery('#uaam-root').on('sortstart.uaamtest sortupdate.uaamtest sortstop.uaamtest sortreceive.uaamtest', event => window.__uaamSortEvents.push(event.type));
    });
    await sourceHandle.dragTo(targetRow, {
      sourcePosition: { x: Math.max(2, Math.floor(sourceBox.width / 2)), y: Math.max(2, Math.floor(sourceBox.height / 2)) },
      targetPosition: { x: Math.floor(targetBox.width / 2), y: Math.min(10, Math.floor(targetBox.height / 2)) }
    });
    await admin.page.waitForTimeout(250);
    const dragDiagnostics = await admin.page.evaluate(id => ({
      events: window.__uaamSortEvents || [],
      draggedGroupId: id,
      groupParent: document.querySelector('li[data-id="' + id + '"]')?.parentElement?.id || '',
      order: Array.from(document.querySelectorAll('#uaam-root > li.uaam-sort-item')).map(node => node.getAttribute('data-id')),
      sortable: !!window.jQuery('#uaam-root').data('ui-sortable'),
      helperCount: document.querySelectorAll('.ui-sortable-helper').length
    }), savedGroupId);
    console.log('UAAM group reorder diagnostics:', JSON.stringify(dragDiagnostics));
    await admin.page.waitForFunction(id => document.querySelector('#uaam-root > li[data-id="toplevel_page_uaam-custom-test-docs"]')?.previousElementSibling?.getAttribute('data-id') === id, savedGroupId, { timeout: 10000 });
    assert.ok(dragDiagnostics.events.includes('sortstop'), 'group drag-and-drop completes in the editor');
    await admin.page.locator('#uaam-undo').click();
    await admin.page.waitForFunction(id => document.querySelector('#uaam-root > li[data-id="toplevel_page_uaam-custom-test-docs"]')?.previousElementSibling?.getAttribute('data-id') !== id, savedGroupId);
    await admin.page.locator('#uaam-redo').click();
    await admin.page.waitForFunction(id => document.querySelector('#uaam-root > li[data-id="toplevel_page_uaam-custom-test-docs"]')?.previousElementSibling?.getAttribute('data-id') === id, savedGroupId);

    const dashboardItem = admin.page.locator('#uaam-root > li[data-id="menu-dashboard"]');
    await dashboardItem.locator(':scope > .uaam-row > .uaam-delete').click();
    assert.ok((await dashboardItem.getAttribute('class')).includes('uaam-hidden-item'), 'Delete hides a regular menu item');
    await dashboardItem.locator(':scope > .uaam-row > .uaam-restore').click();
    assert.ok(!(await dashboardItem.getAttribute('class')).includes('uaam-hidden-item'), 'Restore brings the menu item back');

    // Create a new submenu under a real plugin item that originally had none.
    const qaPluginId = 'toplevel_page_qa-plugin-menu';
    const qaPluginItem = admin.page.locator('#uaam-root > li[data-id="' + qaPluginId + '"]');
    const qaPluginSubmenu = qaPluginItem.locator(':scope > ul.uaam-sort-list');
    const workspaceToggleForComments = admin.page.locator('#uaam-root > li[data-id="group-editor-workspace"] > .uaam-row .uaam-toggle');
    if (await workspaceToggleForComments.getAttribute('aria-expanded') === 'false') await workspaceToggleForComments.click();
    const commentsRow = admin.page.locator('#uaam-root li[data-id="menu-comments"] > .uaam-row');
    await qaPluginSubmenu.waitFor({ state: 'visible' });
    await qaPluginSubmenu.evaluate(element => element.scrollIntoView({ block: 'center', inline: 'nearest' }));
    await commentsRow.scrollIntoViewIfNeeded();
    const commentsSourceBox = await commentsRow.boundingBox();
    const commentsTargetBox = await qaPluginSubmenu.boundingBox();
    console.log('UAAM Comments submenu drag bounds:', JSON.stringify({ source: commentsSourceBox, target: commentsTargetBox }));
    await admin.page.evaluate(() => {
      window.__uaamCommentsDragEvents = [];
      window.jQuery('.uaam-sort-list').on('sortstart.uaamcomments sortreceive.uaamcomments sortupdate.uaamcomments sortstop.uaamcomments', function(event, ui) {
        window.__uaamCommentsDragEvents.push({ type: event.type, list: this.parentElement?.getAttribute('data-id') || this.id || '', item: ui?.item?.attr('data-id') || '' });
      });
    });
    await commentsRow.dragTo(qaPluginSubmenu, { sourcePosition: { x: 120, y: 18 }, targetPosition: { x: 40, y: 12 } });
    const commentsDragDiagnostics = await admin.page.evaluate(id => ({
      events: window.__uaamCommentsDragEvents || [],
      sourceParent: document.querySelector('#uaam-root li[data-id="menu-comments"]')?.parentElement?.outerHTML.slice(0, 250),
      targetChildren: Array.from(document.querySelector('#uaam-root > li[data-id="' + id + '"] > ul')?.children || []).map(node => node.getAttribute('data-id') || node.className)
    }), qaPluginId);
    console.log('UAAM Comments submenu drag diagnostics:', JSON.stringify(commentsDragDiagnostics));
    await admin.page.waitForFunction(id => !!document.querySelector('#uaam-root > li[data-id="' + id + '"] > ul > li[data-id="menu-comments"]'), qaPluginId);
    await admin.page.locator('#uaam-undo').click();
    await admin.page.waitForFunction(() => !!document.querySelector('#uaam-root li[data-id="menu-comments"]'));
    await admin.page.locator('#uaam-redo').click();
    await admin.page.waitForFunction(id => !!document.querySelector('#uaam-root > li[data-id="' + id + '"] > ul > li[data-id="menu-comments"]'), qaPluginId);

    // Move the new parent into a group and then nest it under Posts.
    const dashboardHandle = admin.page.locator('#uaam-root > li[data-id="' + qaPluginId + '"] > .uaam-row .uaam-drag');
    const groupToggle = admin.page.locator('#uaam-root > li[data-id="group-editor-workspace"] > .uaam-row .uaam-toggle');
    if (await groupToggle.getAttribute('aria-expanded') === 'false') await groupToggle.click();
    const groupList = admin.page.locator('#uaam-root > li[data-id="group-editor-workspace"] > ul.uaam-sort-list');
    await groupList.waitFor({ state: 'visible' });
    await dashboardHandle.dragTo(groupList, { sourcePosition: { x: 8, y: 8 }, targetPosition: { x: 40, y: 12 } });
    await admin.page.waitForFunction(() => !!document.querySelector('#uaam-root > li[data-id="group-editor-workspace"] > ul > li[data-id="toplevel_page_qa-plugin-menu"]'));

    const dashboardInGroup = admin.page.locator('#uaam-root > li[data-id="group-editor-workspace"] > ul > li[data-id="toplevel_page_qa-plugin-menu"] > .uaam-row .uaam-drag');
    const postsToggle = admin.page.locator('#uaam-root li[data-id="menu-posts"] > .uaam-row .uaam-toggle').first();
    if (await postsToggle.count() && await postsToggle.getAttribute('aria-expanded') === 'false') await postsToggle.click();
    const postsSubmenu = admin.page.locator('#uaam-root li[data-id="menu-posts"] > ul.uaam-sort-list').first();
    await postsSubmenu.waitFor({ state: 'visible' });
    await dashboardInGroup.dragTo(postsSubmenu, { sourcePosition: { x: 8, y: 8 }, targetPosition: { x: 40, y: 12 } });
    await admin.page.waitForFunction(() => !!document.querySelector('#uaam-root li[data-id="menu-posts"] > ul > li[data-id="toplevel_page_qa-plugin-menu"]'));
    await admin.page.locator('#uaam-undo').click();
    await admin.page.waitForFunction(() => !!document.querySelector('#uaam-root > li[data-id="group-editor-workspace"] > ul > li[data-id="toplevel_page_qa-plugin-menu"]'));
    await admin.page.locator('#uaam-redo').click();
    await admin.page.waitForFunction(() => !!document.querySelector('#uaam-root li[data-id="menu-posts"] > ul > li[data-id="toplevel_page_qa-plugin-menu"]'));
    if (await groupToggle.getAttribute('aria-expanded') === 'false') await groupToggle.click();
    if (await postsToggle.getAttribute('aria-expanded') === 'false') await postsToggle.click();

    const nestedPluginHandle = admin.page.locator('#uaam-root li[data-id="menu-posts"] > ul > li[data-id="' + qaPluginId + '"] > .uaam-row .uaam-drag');
    await nestedPluginHandle.dragTo(targetRow, { sourcePosition: { x: 8, y: 8 }, targetPosition: { x: 30, y: 3 } });
    await admin.page.waitForFunction(id => !!document.querySelector('#uaam-root > li[data-id="' + id + '"]'), qaPluginId);
    if (await postsToggle.getAttribute('aria-expanded') === 'false') await postsToggle.click();
    await admin.page.locator('#uaam-undo').click();
    await admin.page.waitForFunction(id => !!document.querySelector('#uaam-root li[data-id="menu-posts"] > ul > li[data-id="' + id + '"]'), qaPluginId);
    await admin.page.locator('#uaam-redo').click();
    await admin.page.waitForFunction(id => !!document.querySelector('#uaam-root > li[data-id="' + id + '"]'), qaPluginId);
    await admin.page.locator('#uaam-undo').click();
    await admin.page.waitForFunction(id => !!document.querySelector('#uaam-root li[data-id="menu-posts"] > ul > li[data-id="' + id + '"]'), qaPluginId);
    if (await groupToggle.getAttribute('aria-expanded') === 'false') await groupToggle.click();
    if (await postsToggle.getAttribute('aria-expanded') === 'false') await postsToggle.click();

    // Move an existing Posts submenu item into the newly nested plugin menu,
    // then hide it. The real sidebar must not leave a stale copy in the parent.
    const qaPluginToggle = admin.page.locator('#uaam-root li[data-id="' + qaPluginId + '"] > .uaam-row .uaam-toggle');
    if (await qaPluginToggle.count() && await qaPluginToggle.getAttribute('aria-expanded') === 'false') await qaPluginToggle.click();
    const qaPluginNestedList = admin.page.locator('#uaam-root li[data-id="' + qaPluginId + '"] > ul.uaam-sort-list');
    await qaPluginNestedList.waitFor({ state: 'visible' });
    const postNewItem = admin.page.locator('#uaam-root li[data-id="menu-posts"] > ul.uaam-sort-list > li[data-id="post-new.php"]');
    await postNewItem.dragTo(qaPluginNestedList, { sourcePosition: { x: 8, y: 8 }, targetPosition: { x: 40, y: 12 } });
    const nestedPostNew = admin.page.locator('#uaam-root li[data-id="' + qaPluginId + '"] > ul > li[data-id="post-new.php"]');
    await nestedPostNew.waitFor();
    await nestedPostNew.locator(':scope > .uaam-row > .uaam-delete').click();
    assert.equal(await nestedPostNew.getAttribute('data-hidden'), '1', 'Delete marks a nested submenu item hidden');

    const saveResponsePromise = admin.page.waitForResponse(response =>
      response.url().includes('admin-ajax.php') &&
      (response.request().postData() || '').includes('uaam_save_layout')
    );
    await admin.page.click('#uaam-save');
    const saveResponse = await saveResponsePromise;
    assert.equal(saveResponse.status(), 200, 'role layout save request completes');
    const saveJson = await saveResponse.json();
    assert.equal(saveJson.success, true, 'role layout save succeeds');
    await admin.page.waitForTimeout(1100);
    current = await state(admin.page);
    assert.ok(containsLabel(current.role_layouts.editor, 'QA Role Saved'), 'Save writes the role-specific layout');
    const savedDocsIndex = current.role_layouts.editor.findIndex(node => node.id === 'toplevel_page_uaam-custom-test-docs');
    assert.ok(savedDocsIndex > 0 && current.role_layouts.editor[savedDocsIndex - 1].id === savedGroupId, 'group order is saved and restored');
    const postsNode = findNode(current.role_layouts.editor, 'menu-posts');
    assert.ok(postsNode && (postsNode.children || []).some(node => node.id === qaPluginId), 'a menu item without its own submenu can be nested under another item');
    const qaPluginNode = findNode(current.role_layouts.editor, qaPluginId);
    assert.ok(qaPluginNode && (qaPluginNode.children || []).some(node => node.id === 'menu-comments'), 'an item that originally had no submenu can become a submenu parent');
    assert.ok(qaPluginNode && (qaPluginNode.children || []).some(node => node.id === 'post-new.php' && Number(node.hidden) === 1), 'hidden submenu items remain in their saved nested location');

    editor = await login(browser, 'editoruser', 'uaam-test-password');
    await editor.page.goto(BASE + '/wp-admin/index.php', { waitUntil: 'networkidle' });
    await editor.page.locator('#adminmenu .uaam-custom-group .wp-menu-name').filter({ hasText: 'Editor Workspace' }).waitFor();
    const liveNestedPlugin = editor.page.locator('#adminmenu li#menu-posts .wp-submenu a[href*="qa-plugin-menu"]');
    await liveNestedPlugin.waitFor();
    assert.equal(await liveNestedPlugin.count(), 1, 'saved role layout and nested plugin menu appear in the real WordPress sidebar');
    assert.equal(await editor.page.locator('#adminmenu a[href="post-new.php"]').count(), 0, 'a hidden nested submenu item is removed from the real sidebar, not left in its original parent');
    await editor.context.close();
    editor = null;

    // Save a template from the selected role and apply a different template to that role.
    const saveTemplateForm = admin.page.locator('form:has(input[name="action"][value="uaam_pro_save_template"])');
    await saveTemplateForm.locator('input[name="template_name"]').fill('Role Layout Snapshot');
    await saveTemplateForm.locator('button').click();
    await admin.page.waitForLoadState('networkidle');
    current = await state(admin.page);
    assert.ok(Object.values(current.templates).some(item => item.name === 'Role Layout Snapshot'), 'template saves the selected role layout');

    const applyTemplateForm = admin.page.locator('form:has(input[name="action"][value="uaam_pro_apply_template"])').first();
    await applyTemplateForm.locator('button').first().click();
    await admin.page.waitForLoadState('networkidle');
    current = await state(admin.page);
    assert.ok(containsLabel(current.role_layouts.editor, 'QA Template'), 'template applies to the selected role, not the personal layout');

    // Export/import must preserve role layouts and map hidden users by login/email, not numeric IDs.
    const [download] = await Promise.all([
      admin.page.waitForEvent('download'),
      admin.page.locator('a[href*="uaam_pro_export"]').click()
    ]);
    const downloadPath = await download.path();
    const backup = JSON.parse(fs.readFileSync(downloadPath, 'utf8'));
    const originalEditorKey = Object.keys(backup.user_hidden || {}).find(key => backup.user_hidden[key].user_login === 'editoruser');
    const exportedEditor = originalEditorKey ? backup.user_hidden[originalEditorKey] : null;
    assert.ok(exportedEditor && exportedEditor.hidden_ids.includes('menu-comments'), 'export identifies hidden users by login/email');
    const editorId = Number(originalEditorKey.replace('user-', ''));
    const originalLayoutKey = Object.keys(backup.user_layouts || {}).find(key => backup.user_layouts[key].user_login === 'editoruser');
    const exportedPersonalLayout = originalLayoutKey ? backup.user_layouts[originalLayoutKey] : null;
    assert.ok(exportedPersonalLayout && containsLabel(exportedPersonalLayout.layout, 'Editor Personal Layout'), 'export includes every personal user menu layout');
    // Simulate a different site's user-ID sequence; import must resolve by login/email.
    backup.user_hidden['user-99999'] = exportedEditor;
    delete backup.user_hidden[originalEditorKey];
    backup.user_layouts['user-99998'] = exportedPersonalLayout;
    delete backup.user_layouts[originalLayoutKey];

    await admin.page.goto(SETTINGS + '&uaam_edit_role=editor', { waitUntil: 'networkidle' });
    const importForm = admin.page.locator('form:has(input[name="action"][value="uaam_pro_import"])');
    await importForm.locator('textarea[name="settings_json"]').fill(JSON.stringify(backup));
    await importForm.locator('button').click();
    await admin.page.waitForLoadState('networkidle');
    current = await state(admin.page);
    assert.ok(current.user_hidden[editorId] && current.user_hidden[editorId].includes('menu-comments'), 'import restores user visibility by login/email even when the exported numeric ID differs');
    assert.ok(containsLabel(current.editor_personal_layout, 'Editor Personal Layout'), 'import restores personal user layouts by login/email');

    // The lock owner can edit; a second administrator cannot save while locked.
    const lockForm = admin.page.locator('form:has(input[name="action"][value="uaam_pro_toggle_lock"])');
    await lockForm.locator('button').click();
    await admin.page.waitForLoadState('networkidle');
    current = await state(admin.page);
    assert.equal(Number(current.lock.locked), 1, 'menu lock is enabled by its owner');

    secondAdmin = await login(browser, 'secondadmin', 'uaam-test-password');
    await secondAdmin.page.goto(SETTINGS, { waitUntil: 'networkidle' });
    await secondAdmin.page.locator('.notice.notice-warning').waitFor();
    const secondAdminLockState = await state(secondAdmin.page);
    console.log('UAAM lock ownership diagnostics:', JSON.stringify({
      lock: secondAdminLockState.lock,
      current_user_id: secondAdminLockState.current_user_id,
      admin_user_id: current.current_user_id
    }));
    const blockedStatus = await secondAdmin.page.evaluate(async () => {
      const body = new URLSearchParams();
      body.set('action', 'uaam_save_layout');
      body.set('nonce', window.UAAM.nonce);
      body.set('layout', '[]');
      const response = await fetch(window.UAAM.ajax, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      });
      return response.status;
    });
    assert.equal(blockedStatus, 403, 'another administrator cannot save over a locked menu');
    const lockedImportForm = secondAdmin.page.locator('form:has(input[name="action"][value="uaam_pro_import"])');
    const blockedImportResult = await lockedImportForm.evaluate(async form => {
      const body = new FormData(form);
      body.set('settings_json', JSON.stringify({ layout: [] }));
      const actionUrl = form.getAttribute('action') || window.location.href;
      const response = await fetch(actionUrl, { method: 'POST', credentials: 'same-origin', body });
      return {
        status: response.status,
        url: response.url,
        redirected: response.redirected,
        action: actionUrl,
        responseText: (await response.text()).slice(0, 180)
      };
    });
    console.log('UAAM locked import diagnostics:', JSON.stringify(blockedImportResult));
    assert.equal(blockedImportResult.status, 403, 'another administrator cannot bypass the lock by importing a menu backup');

    // Release the test lock as its owner.
    await admin.page.goto(SETTINGS, { waitUntil: 'networkidle' });
    const ownerLockForm = admin.page.locator('form:has(input[name="action"][value="uaam_pro_toggle_lock"])');
    await ownerLockForm.locator('button').click();
    await admin.page.waitForLoadState('networkidle');
    current = await state(admin.page);
    assert.equal(Number(current.lock.locked || 0), 0, 'menu lock can be released by its owner');

    console.log('UA Admin Menu PRO integration tests: OK');
  } finally {
    if (editor) await editor.context.close();
    if (secondAdmin) await secondAdmin.context.close();
    if (admin) await admin.context.close();
    await browser.close();
  }
})();
