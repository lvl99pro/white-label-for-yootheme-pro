// Joomla logo and admin icon (0.2.0): media fields in the plugin options, then the computed styles of
// the administrator menu icon and the customizer sidebar logo.
// Placeholders filled by run.sh: BRAND_VALUE, THEME_ID, EXTENSION_ID.
async page => {
  const base = 'http://localhost:8090/administrator/index.php';
  const brand = 'BRAND_VALUE';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const messages = () => page.locator('#system-message-container').innerText().catch(() => '');
  const pseudo = (selector, which) => page.evaluate(([sel, w]) => {
    const el = document.querySelector(sel);
    if (!el) return null;
    const s = getComputedStyle(el, w);
    return { content: s.content, mask: s.maskImage || s.webkitMaskImage, bg: s.backgroundImage, h: s.height };
  }, [selector, which]);

  page.on('dialog', d => d.accept().catch(() => {}));
  await page.route(u => u.href.includes('guidedtours'), r => r.abort());
  await page.context().clearCookies();
  await page.goto(base);
  await page.fill('#mod-login-username', 'admin');
  await page.fill('#mod-login-password', 'yootheme-local-123');
  await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);

  // The value the media field's picker writes: a path under images/ plus Joomla's adapter suffix.
  const value = name => `images/whitelabel-e2e/${name}.png#joomlaImage://local-images/whitelabel-e2e/${name}.png?width=32&height=32`;
  await page.goto(`${base}?option=com_plugins&task=plugin.edit&extension_id=EXTENSION_ID`);
  const fields = await page.evaluate(([logo, icon]) => {
    const set = (id, v) => { const el = document.getElementById(id); if (!el) return false; el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); return true; };
    return set('jform_params_logo', logo) && set('jform_params_icon', icon);
  }, [value('logo'), value('icon')]);
  check('options: logo and icon media fields present', fields);
  await Promise.all([page.waitForNavigation(), page.locator('button.button-save').click()]);
  check('options: saved', /saved/i.test(await messages()), (await messages()).slice(0, 160));

  await page.goto(base);
  const menu = await pseudo('.yo-quicklink-menu', null);
  check('admin menu: icon is the agency icon as a mask', menu && /whitelabel-e2e\/icon\.png/.test(menu.mask), JSON.stringify(menu));
  // run.sh publishes YOOtheme's quick icon module for this script (an empty box in YOOtheme itself).
  const quick = await pseudo('.quickicon-icon .yo-quicklink-cpanel', null);
  check('dashboard quick icon: the agency icon as a mask', quick && /whitelabel-e2e\/icon\.png/.test(quick.mask), JSON.stringify(quick));

  await page.goto(`${base}?option=com_ajax&templateStyle=THEME_ID&p=customizer&format=html`);
  await page.waitForFunction(() => window.yootheme && yootheme.customizer && document.querySelector('.yo-sidebar-logo'), null, { timeout: 45000 });
  await page.waitForTimeout(1000);
  const logo = await pseudo('.yo-sidebar-logo', '::after');
  const aria = await page.locator('.yo-sidebar-logo').getAttribute('aria-label');
  check('customizer: sidebar logo is the agency image, 40px high',
    logo && /whitelabel-e2e\/logo\.png/.test(logo.bg) && logo.content === '""' && logo.h === '40px', JSON.stringify(logo));
  check('customizer: logo image keeps the brand as accessible name', aria === brand, aria);

  return JSON.stringify(results);
}
