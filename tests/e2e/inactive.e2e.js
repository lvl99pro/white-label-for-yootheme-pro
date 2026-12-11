// Plugin deactivated: YOOtheme's own name is back.
async page => {
  const base = 'http://localhost:8080';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });

  await page.context().clearCookies();
  await page.goto(`${base}/wp-login.php`);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'yootheme-local-123');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  const item = (await page.locator('#adminmenu a[href*="yootheme=customizer"]').first().innerText()).trim();
  check('plugin off: admin menu item reads YOOtheme again', item === 'YOOtheme', item);

  return JSON.stringify(results);
}
