// Agency checks: settings page (nonce, validation), WP admin surfaces, customizer as agency.
// Run by tests/e2e/run.sh with `playwright-cli run-code`; returns a JSON list of {name, pass, detail}.
async page => {
  const base = 'http://localhost:8080';
  const brand = 'BRAND_VALUE';
  const help = 'https://help.acme.example/';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });

  await page.context().clearCookies();
  await page.goto(`${base}/wp-login.php`);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'yootheme-local-123');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);

  // YOOtheme's own entries: the admin menu item links to the customizer route; the admin bar node id is "yootheme".
  const menuItem = () => page.locator('#adminmenu a[href*="yootheme=customizer"]').first().innerText();
  const before = (await menuItem()).trim();
  check('admin menu item reads YOOtheme before any setting', before === 'YOOtheme', before);

  // CSRF guard: a POST without a nonce must be refused.
  const forged = await page.request.post(`${base}/wp-admin/admin-post.php`, { form: { action: 'whitelabel_save', brand: 'Forged' } });
  check('settings: save without nonce is refused', forged.status() >= 400 || /link you followed has expired/i.test(await forged.text()), `status ${forged.status()}`);

  await page.goto(`${base}/wp-admin/options-general.php?page=whitelabel`);
  check('settings: page renders with defaults', await page.locator('#whitelabel-hide_technical').isChecked() && await page.locator('#whitelabel-hide_help').isChecked());

  await page.fill('#whitelabel-brand', brand);
  await page.fill('#whitelabel-help_url', 'http://insecure.example/');
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  let wrap = await page.locator('.wrap').innerText();
  check('settings: http help URL is rejected', wrap.includes('were invalid') && wrap.includes('help_url'), wrap.slice(0, 160));
  check('settings: valid brand saved alongside the rejected URL', (await page.inputValue('#whitelabel-brand')) === brand && (await page.inputValue('#whitelabel-help_url')) === '');

  await page.fill('#whitelabel-help_url', help);
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  wrap = await page.locator('.wrap').innerText();
  check('settings: saved', wrap.includes('Settings saved'), wrap.slice(0, 160));

  const menu = (await menuItem()).trim();
  check('WP admin menu item shows the brand', menu === brand, menu);

  await page.goto(`${base}/`);
  const bar = (await page.locator('#wp-admin-bar-yootheme').innerText().catch(() => '')).trim();
  const barTitle = await page.locator('#wp-admin-bar-yootheme > a').getAttribute('title').catch(() => '');
  check('front-end admin bar button shows the brand', bar.includes(brand) && !bar.includes('YOOtheme') && barTitle === brand, `${bar} / ${barTitle}`);

  await page.goto(`${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer`);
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
