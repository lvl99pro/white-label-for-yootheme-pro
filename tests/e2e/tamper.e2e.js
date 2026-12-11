// Saves the customizer as LOGIN_USER while injecting new values for protected keys into the real
// save request, including a field a third-party module added to a hidden panel (thirdparty/). run.sh then reads the stored config: a client must not change them, the
// agency (control) must.
async page => {
  const base = 'BASE_URL';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });

  await page.context().clearCookies();
  await page.route(u => u.href.includes('guidedtours'), r => r.abort());
  if (base.includes(':8090')) {
    await page.goto(`${base}/administrator/index.php`);
    await page.fill('#mod-login-username', 'LOGIN_USER');
    await page.fill('#mod-login-password', 'LOGIN_PASSWORD');
    await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);
  } else {
    await page.goto(`${base}/wp-login.php`);
    await page.fill('#user_login', 'LOGIN_USER');
    await page.fill('#user_pass', 'LOGIN_PASSWORD');
    await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  }
  const ajax = base.includes(':8090') ? 'com_ajax' : 'admin-ajax.php';
  const customizer = base.includes(':8090')
    ? `${base}/administrator/index.php?option=com_ajax&templateStyle=THEME_ID&p=customizer&format=html`
    : `${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer`;

  let injected = false;
  await page.route(u => u.href.includes(ajax), async (route, req) => {
    const body = req.postData() || '';
    if (req.method() !== 'POST' || !body.includes('"config"')) return route.continue();
    const o = JSON.parse(body);
    o.config.yootheme_apikey = 'E2E-ATTACK';
    o.config.webp = true;
    o.config.whitelabel_e2e_field = 'E2E-ATTACK';
    injected = true;
    return route.continue({ postData: JSON.stringify(o) });
  });

  // Leaving a customizer with unsaved changes opens a beforeunload dialog; accept it.
  page.on('dialog', d => d.accept().catch(() => {}));

  // The shared sandbox runs a Layout Sync spike that answers 409 when another tab saved the config
  // after this one opened it. Reload and retry, as a user would.
  let resp = null;
  let keyChecked = false;
  for (let attempt = 1; attempt <= 3; attempt++) {
    await page.goto(customizer);
    // The shared sandbox sometimes stalls a customizer load: count it as a failed attempt.
    const loaded = await page.waitForFunction(() => window.yootheme && yootheme.customizer && document.querySelector('.yo-sidebar-logo'), null, { timeout: 45000 }).then(() => true, () => false);
    if (!loaded) {
      check(`tamper (LABEL): customizer loaded (attempt ${attempt})`, attempt < 3, 'timeout');
      continue;
    }
    await page.waitForTimeout(1500);
    if (!keyChecked) {
      keyChecked = true;
      // The sentinel API key must not reach a client's browser; the agency (control) still gets it.
      const key = await page.evaluate(() => yootheme.customizer.config?.yootheme_apikey ?? null);
      const want = 'EXPECT_KEY' === 'present';
      check('tamper (LABEL): API key in customizer data is EXPECT_KEY', want ? typeof key === 'string' && key.includes('E2E-') : key === null, String(key));
    }
    await page.getByRole('link', { name: 'Settings', exact: true }).first().click();
    await page.waitForTimeout(800);
    await page.getByRole('link', { name: 'External Services', exact: true }).first().click();
    await page.waitForTimeout(800);
    await page.getByRole('textbox', { name: 'Campaign Monitor API Token' }).fill('LEGIT_VALUE');
    await page.waitForTimeout(800);
    [resp] = await Promise.all([
      page.waitForResponse(r => r.request().method() === 'POST' && r.url().includes(ajax) && (r.request().postData() || '').includes('"config"'), { timeout: 60000 }),
      page.getByRole('button', { name: 'Save', exact: true }).click(),
    ]);
    if (resp.status() !== 409) break;
  }
  check('tamper (LABEL): save request intercepted and injected', injected);
  if (!keyChecked) check('tamper (LABEL): API key in customizer data is EXPECT_KEY', false, 'customizer never loaded');
  if (!resp) return JSON.stringify(results);
  check('tamper (LABEL): save accepted', resp.status() === 200, `status ${resp.status()}`);
  await page.unrouteAll({ behavior: 'ignoreErrors' });

  return JSON.stringify(results);
}
