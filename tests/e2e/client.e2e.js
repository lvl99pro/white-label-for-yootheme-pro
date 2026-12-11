// Client view: technical panels and help removed, brand applied.
async page => {
  const base = 'http://localhost:8080';
  const brand = 'BRAND_VALUE';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });

  await page.context().clearCookies();
  await page.goto(`${base}/wp-login.php`);
  await page.fill('#user_login', 'CLIENT_USER');
  await page.fill('#user_pass', 'CLIENT_PASSWORD');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);

  const forbidden = await page.goto(`${base}/wp-admin/options-general.php?page=whitelabel`);
  check('client: settings page is not reachable', forbidden.status() === 403 || /not allowed/i.test(await page.content()), `status ${forbidden.status()}`);

  await page.goto(`${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer`);
  await page.waitForFunction(() => window.yootheme && yootheme.customizer && document.querySelector('.yo-sidebar-logo'), null, { timeout: 30000 });
  await page.waitForTimeout(1500);
  const data = await page.evaluate(() => {
    let lists = 0;
    (function walk(x) { if (x && typeof x === 'object') for (const [k, v] of Object.entries(x)) { if (k === 'help' && typeof v === 'object') lists++; else walk(v); } })(yootheme.customizer);
    return { name: yootheme.customizer.name, lists };
  });
  check('customizer (client): name is the brand', data.name === brand, data.name);
  check('customizer (client): no help lists', data.lists === 0, data.lists);

  await page.getByRole('link', { name: 'Layout', exact: true }).first().click();
  await page.waitForTimeout(1000);
  check('customizer (client): no help button in Layout', (await page.locator('button[aria-label=Help]').count()) === 0);
  await page.goBack().catch(() => {});

  await page.goto(`${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer`);
  await page.waitForFunction(() => window.yootheme && yootheme.customizer && document.querySelector('.yo-sidebar-logo'), null, { timeout: 30000 });
  await page.waitForTimeout(1000);
  await page.getByRole('link', { name: 'Settings', exact: true }).first().click();
  await page.waitForTimeout(1000);
  const items = await page.evaluate(() => [...document.querySelectorAll('.yo-sidebar a')].map(a => a.textContent.trim()));
  check('customizer (client): technical items hidden', ['API Key', 'Advanced', 'System Check', 'About'].every(i => !items.includes(i)) && items.includes('External Services'), items.join(','));

  return JSON.stringify(results);
}
