// Saves the YOOtheme template style through Joomla's own form (com_templates, task style.save) as
// LOGIN_USER, with an edited `jform[params][config]`: a path that never reaches YOOtheme's
// config.save. run.sh then reads the stored config: a client must not change protected keys.
async page => {
  const base = 'http://localhost:8090/administrator/index.php';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });

  await page.context().clearCookies();
  await page.route(u => u.href.includes('guidedtours'), r => r.abort());
  await page.goto(base);
  await page.fill('#mod-login-username', 'LOGIN_USER');
  await page.fill('#mod-login-password', 'LOGIN_PASSWORD');
  await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);

  await page.goto(`${base}?option=com_templates&task=style.edit&id=THEME_ID`);
  const out = await page.evaluate(async () => {
    const f = document.forms.adminForm;
    const input = f && f.querySelector('[name="jform[params][config]"]');
    if (!input) return { error: `no config field at ${location.href}` };
    const c = JSON.parse(input.value || '{}');
    c.webp = true;
    c.whitelabel_e2e_field = 'E2E-ATTACK';
    c.cmonitor_api = 'LEGIT_VALUE';
    input.value = JSON.stringify(c);
    f.elements.task.value = 'style.save';
    const r = await fetch(f.action, { method: 'POST', body: new FormData(f), credentials: 'same-origin' });
    const html = await r.text();
    return { status: r.status, saved: /alert-success|Style saved/i.test(html), message: (html.match(/<joomla-alert[\s\S]{0,400}?<\/joomla-alert>/) || [''])[0].replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160) };
  });
  check('style form (LABEL): edited config submitted and saved', !out.error && out.status === 200 && out.saved, JSON.stringify(out));

  return JSON.stringify(results);
}
