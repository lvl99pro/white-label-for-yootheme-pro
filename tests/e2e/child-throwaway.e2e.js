// Throwaway WordPress (tests/e2e/throwaway): the child theme is installed and active. Checks the
// Themes screen, YOOtheme's customizer under the child, and that a second download is refused.
// Placeholders filled by run.sh: BRAND_VALUE, SLUG_VALUE.
async page => {
  const base = 'http://localhost:8085';
  const brand = 'BRAND_VALUE';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });

  await page.context().clearCookies();
  await page.goto(`${base}/wp-login.php`);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'throwaway-local-123');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);

  await page.goto(`${base}/wp-admin/themes.php`);
  const active = (await page.locator('.theme.active .theme-name').innerText().catch(() => '')).trim();
  const shot = await page.locator('.theme.active .theme-screenshot img').getAttribute('src').catch(() => '');
  check('Themes screen: the active theme is the brand', active.includes(brand) && !/yootheme/i.test(active.replace('Active:', '')), active);
  check('Themes screen: the brand screenshot', /\/SLUG_VALUE\/screenshot\.png/.test(shot || ''), shot);

  await page.goto(`${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer`);
  const ok = await page.waitForFunction(() => window.yootheme && yootheme.customizer && document.querySelector('.yo-sidebar-logo'), null, { timeout: 45000 }).then(() => true, () => false);
  check('YOOtheme customizer opens with the child theme active', ok);

  await page.goto(`${base}/wp-admin/options-general.php?page=whitelabel`);
  const problem = await page.locator('#whitelabel-child-problem').innerText().catch(() => '');
  check('settings: a second download is refused while the theme folder exists', problem.includes('already exists') && problem.includes('SLUG_VALUE'), problem);

  return JSON.stringify(results);
}
