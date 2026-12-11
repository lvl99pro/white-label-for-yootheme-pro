// Joomla client view (Administrator group: can edit templates, is not a Super User).
async page => {
  const base = 'http://localhost:8090/administrator/index.php';
  const brand = 'BRAND_VALUE';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });

  page.on('dialog', d => d.accept().catch(() => {}));
  await page.route(u => u.href.includes('guidedtours'), r => r.abort());
  await page.context().clearCookies();
  await page.goto(base);
  await page.fill('#mod-login-username', 'CLIENT_USER');
  await page.fill('#mod-login-password', 'CLIENT_PASSWORD');
  await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);

  const labels = (await page.locator('.sidebar-item-title').allTextContents()).map(t => t.trim());
  check('client: admin menu shows the brand', labels.includes(brand) && !labels.includes('YOOtheme'), labels.join(','));

  await page.goto(`${base}?option=com_ajax&templateStyle=THEME_ID&p=customizer&format=html`);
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

  await page.goto(`${base}?option=com_ajax&templateStyle=THEME_ID&p=customizer&format=html`);
  await page.waitForFunction(() => window.yootheme && yootheme.customizer && document.querySelector('.yo-sidebar-logo'), null, { timeout: 30000 });
  await page.waitForTimeout(1000);
  await page.getByRole('link', { name: 'Settings', exact: true }).first().click();
  await page.waitForTimeout(1000);
  const items = await page.evaluate(() => [...document.querySelectorAll('.yo-sidebar a')].map(a => a.textContent.trim()));
  check('customizer (client): technical items hidden', ['API Key', 'Advanced', 'System Check', 'About'].every(i => !items.includes(i)) && items.includes('External Services'), items.join(','));

  return JSON.stringify(results);
}
