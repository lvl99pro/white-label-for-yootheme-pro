// Saves the customizer as LOGIN_USER while injecting new values for two protected keys into the
// real save request. run.sh then reads the stored config: a client must not change them, the
// agency (control) must.
async page => {
  const base = 'http://localhost:8080';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });

  await page.context().clearCookies();
  await page.goto(`${base}/wp-login.php`);
  await page.fill('#user_login', 'LOGIN_USER');
  await page.fill('#user_pass', 'LOGIN_PASSWORD');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);

  let injected = false;
  await page.route(u => u.href.includes('admin-ajax.php'), async (route, req) => {
    const body = req.postData() || '';
    if (req.method() !== 'POST' || !body.includes('"config"')) return route.continue();
    const o = JSON.parse(body);
    o.config.yootheme_apikey = 'E2E-ATTACK';
    o.config.webp = true;
    injected = true;
    return route.continue({ postData: JSON.stringify(o) });
  });

  // Leaving a customizer with unsaved changes opens a beforeunload dialog; accept it.
  page.on('dialog', d => d.accept().catch(() => {}));

  // The shared sandbox runs a Layout Sync spike that answers 409 when another tab saved the config
  // after this one opened it. Reload and retry, as a user would.
  let resp;
  for (let attempt = 1; attempt <= 3; attempt++) {
    await page.goto(`${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer`);
    await page.waitForFunction(() => window.yootheme && yootheme.customizer && document.querySelector('.yo-sidebar-logo'), null, { timeout: 30000 });
    await page.waitForTimeout(1500);
    await page.getByRole('link', { name: 'Settings', exact: true }).first().click();
    await page.waitForTimeout(800);
    await page.getByRole('link', { name: 'External Services', exact: true }).first().click();
    await page.waitForTimeout(800);
    await page.getByRole('textbox', { name: 'Campaign Monitor API Token' }).fill('LEGIT_VALUE');
    await page.waitForTimeout(800);
    [resp] = await Promise.all([
      page.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('admin-ajax.php') && (r.request().postData() || '').includes('"config"'), { timeout: 20000 }),
      page.getByRole('button', { name: 'Save', exact: true }).click(),
    ]);
    if (resp.status() !== 409) break;
  }
  check('tamper (LABEL): save request intercepted and injected', injected);
  check('tamper (LABEL): save accepted', resp.status() === 200, `status ${resp.status()}`);
  await page.unrouteAll({ behavior: 'ignoreErrors' });

  return JSON.stringify(results);
}
