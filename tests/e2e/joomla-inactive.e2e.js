// Plugin disabled: YOOtheme's own name is back in the Joomla admin menu.
async page => {
  const base = 'http://localhost:8090/administrator/index.php';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });

  await page.route(u => u.href.includes('guidedtours'), r => r.abort());
  await page.context().clearCookies();
  await page.goto(base);
  await page.fill('#mod-login-username', 'admin');
  await page.fill('#mod-login-password', 'yootheme-local-123');
  await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);
  const labels = (await page.locator('.sidebar-item-title').allTextContents()).map(t => t.trim());
  check('plugin off: admin menu reads YOOtheme again', labels.includes('YOOtheme'), labels.join(','));

  return JSON.stringify(results);
}
