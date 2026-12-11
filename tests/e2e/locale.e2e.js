// The client's locale is de_DE (set by run.sh): the brand replaces "YOOtheme" inside YOOtheme's own
// German translation of "YOOtheme Help", so the rest of the string stays German.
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

  await page.goto(`${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer`);
  await page.waitForFunction(() => window.yootheme && yootheme.customizer, null, { timeout: 30000 });
  const data = await page.evaluate(() => ({ code: yootheme.config?.locale, locales: Object.keys(yootheme.config?.locales || {}), help: Object.values(yootheme.config?.locales || {})[0]?.['YOOtheme Help'] }));
  check('locale de_DE: "YOOtheme Help" reads "<brand> Hilfe"', data.help === `${brand} Hilfe`, JSON.stringify(data));

  return JSON.stringify(results);
}
