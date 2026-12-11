// WordPress logo and admin icon (0.2.0): media picker on the settings page, then the computed styles
// of the customizer sidebar logo, the admin menu icon and the front-end admin bar icon.
// Placeholders filled by run.sh: BRAND_VALUE, LOGO_ID, ICON_ID.
async page => {
  const base = 'http://localhost:8080';
  const brand = 'BRAND_VALUE';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const pseudo = (selector, which) => page.evaluate(([sel, w]) => {
    const el = document.querySelector(sel);
    if (!el) return null;
    const s = getComputedStyle(el, w);
    return { content: s.content, mask: s.maskImage || s.webkitMaskImage, bg: s.backgroundImage, bgColor: s.backgroundColor, color: s.color, w: s.width, h: s.height };
  }, [selector, which]);

  await page.context().clearCookies();
  await page.goto(`${base}/wp-login.php`);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'yootheme-local-123');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);

  const settings = `${base}/wp-admin/options-general.php?page=whitelabel`;
  await page.goto(settings);

  // An ID that names no image of this site is refused (the form only ever sends picker IDs).
  await page.evaluate(() => { document.querySelector('#whitelabel-logo').value = '999999999'; });
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  const wrap = await page.locator('.wrap').innerText();
  check('settings: an ID that is not an image is rejected', wrap.includes('were invalid') && wrap.includes('logo') && (await page.inputValue('#whitelabel-logo')) === '', wrap.slice(0, 160));

  const pick = async (field, id) => {
    await page.locator(`.whitelabel-media:has(#whitelabel-${field}) .whitelabel-choose`).click();
    const modal = page.locator('.media-modal:visible');
    // The modal opens on "Upload files" when the user has not browsed the library before.
    await modal.locator('#menu-item-browse').click();
    await modal.locator(`li.attachment[data-id="${id}"]`).click({ timeout: 20000 });
    await modal.locator('.media-button-select').click();
    await modal.waitFor({ state: 'hidden' });
  };
  await pick('logo', 'LOGO_ID');
  await pick('icon', 'ICON_ID');
  const picked = [await page.inputValue('#whitelabel-logo'), await page.inputValue('#whitelabel-icon')].join();
  const preview = await page.locator('.whitelabel-media:has(#whitelabel-logo) img').getAttribute('src');
  check('settings: the media picker fills the attachment IDs and a preview', picked === 'LOGO_ID,ICON_ID' && /whitelabel-e2e-logo/.test(preview || ''), `${picked} / ${preview}`);

  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  const saved = await page.locator('.wrap').innerText();
  check('settings: logo and icon saved', saved.includes('Settings saved') && (await page.inputValue('#whitelabel-logo')) === 'LOGO_ID' && (await page.inputValue('#whitelabel-icon')) === 'ICON_ID', saved.slice(0, 160));

  const menu = await pseudo('#toplevel_page_admin-ajax-action-yootheme-yootheme-customizer div.wp-menu-image', '::before');
  check('admin menu: icon is the agency icon as a mask in the text colour',
    menu && /whitelabel-e2e-icon[^"]*\.png/.test(menu.mask) && menu.content === '""' && menu.bgColor === menu.color, JSON.stringify(menu));

  await page.goto(`${base}/`);
  const bar = await pseudo('#wp-admin-bar-yootheme .ab-icon', '::before');
  check('front-end admin bar: icon is the agency icon as a mask, 20px',
    bar && /whitelabel-e2e-icon[^"]*\.png/.test(bar.mask) && bar.content === '""' && bar.w === '20px' && bar.h === '20px', JSON.stringify(bar));

  await page.goto(`${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer`);
  await page.waitForFunction(() => window.yootheme && yootheme.customizer && document.querySelector('.yo-sidebar-logo'), null, { timeout: 45000 });
  await page.waitForTimeout(1000);
  const logo = await pseudo('.yo-sidebar-logo', '::after');
  const aria = await page.locator('.yo-sidebar-logo').getAttribute('aria-label');
  check('customizer: sidebar logo is the agency image, 40px high',
    logo && /whitelabel-e2e-logo[^"]*\.png/.test(logo.bg) && logo.content === '""' && logo.h === '40px', JSON.stringify(logo));
  check('customizer: logo image keeps the brand as accessible name', aria === brand, aria);

  return JSON.stringify(results);
}
