// Joomla agency checks: plugin options form, admin labels, customizer as Super User.
// Placeholders filled by run.sh: BRAND_VALUE, THEME_ID, EXTENSION_ID.
async page => {
  const base = 'http://localhost:8090/administrator/index.php';
  const brand = 'BRAND_VALUE';
  const help = 'https://help.acme.example/';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const menuLabel = async () => (await page.locator('.sidebar-item-title').allTextContents()).map(t => t.trim()).filter(t => t === 'YOOtheme' || t === brand);
  const messages = () => page.locator('#system-message-container').innerText().catch(() => '');

  page.on('dialog', d => d.accept().catch(() => {}));
  await page.route(u => u.href.includes('guidedtours'), r => r.abort());
  await page.context().clearCookies();
  await page.goto(base);
  await page.fill('#mod-login-username', 'admin');
  await page.fill('#mod-login-password', 'yootheme-local-123');
  await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);

  check('admin menu reads YOOtheme before any setting', (await menuLabel()).join() === 'YOOtheme', (await menuLabel()).join());

  await page.goto(`${base}?option=com_plugins&task=plugin.edit&extension_id=EXTENSION_ID`);
  await page.fill('#jform_params_brand', brand);
  await page.fill('#jform_params_help_url', 'http://insecure.example/');
  await Promise.all([page.waitForNavigation(), page.locator('button.button-apply').click()]);
  check('options: http help URL is rejected', /invalid|not.*valid/i.test(await messages()), (await messages()).slice(0, 160));

  await page.fill('#jform_params_brand', brand);
  await page.fill('#jform_params_help_url', help);
  await Promise.all([page.waitForNavigation(), page.locator('button.button-save').click()]);
  check('options: saved', /saved/i.test(await messages()), (await messages()).slice(0, 160));

  await page.goto(base);
  check('admin menu shows the brand', (await menuLabel()).join() === brand, (await menuLabel()).join());

  await page.goto(`${base}?option=com_plugins&view=plugins&filter[search]=framework`);
  const names = (await page.locator('table tbody tr th a, table tbody tr td a').allTextContents()).map(t => t.trim());
  check('plugins list shows "System - <brand> Framework"', names.includes(`System - ${brand} Framework`) && !names.includes('System - YOOtheme Framework'), names.slice(0, 5).join(' | '));

  await page.goto(`${base}?option=com_ajax&templateStyle=THEME_ID&p=customizer&format=html`);
  await page.waitForFunction(() => window.yootheme && yootheme.customizer && document.querySelector('.yo-sidebar-logo'), null, { timeout: 30000 });
  await page.waitForTimeout(1500);
  const data = await page.evaluate(() => {
    let lists = 0;
    (function walk(x) { if (x && typeof x === 'object') for (const [k, v] of Object.entries(x)) { if (k === 'help' && typeof v === 'object') lists++; else walk(v); } })(yootheme.customizer);
    const locale = Object.values(yootheme.config?.locales || {})[0] || {};
    const logo = document.querySelector('.yo-sidebar-logo');
    return { name: yootheme.customizer.name, help: yootheme.customizer.help, helpString: locale['YOOtheme Help'], lists, after: getComputedStyle(logo, '::after').content, aria: logo.getAttribute('aria-label') };
  });
  check('customizer: name is the brand', data.name === brand, data.name);
  check('customizer: help URL is the agency URL', data.help === help, data.help);
  check('customizer: "YOOtheme Help" string is rebranded', data.helpString === `${brand} Help`, data.helpString);
  check('customizer: logo shows the brand', data.after === JSON.stringify(brand), data.after);
  check('customizer: logo accessible name is the brand', data.aria === brand, data.aria);
  check('customizer (agency): help lists kept', data.lists > 0, data.lists);

  await page.getByRole('link', { name: 'Settings', exact: true }).first().click();
  await page.waitForTimeout(1000);
  const items = await page.evaluate(() => [...document.querySelectorAll('.yo-sidebar a')].map(a => a.textContent.trim()));
  check('customizer (agency): API Key, Advanced, System Check, About visible', ['API Key', 'Advanced', 'System Check', 'About'].every(i => items.includes(i)), items.join(','));

  return JSON.stringify(results);
}
