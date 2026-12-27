// Run against a disposable local stack. Creates one survey and submits a response.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const { randomUUID } = require('node:crypto');

// Read the admin login from the repository's .env (written by scripts/init-env.sh) unless already set.
const envFile = require('path').join(__dirname, '..', '.env');
if (require('fs').existsSync(envFile)) {
  for (const line of require('fs').readFileSync(envFile, 'utf8').split(/\r?\n/)) {
    const m = line.match(/^([A-Z_]+)=(.*)$/);
    if (m && process.env[m[1]] === undefined) process.env[m[1]] = m[2];
  }
}
if (!process.env.ADMIN_EMAIL || !process.env.ADMIN_PASSWORD) {
  console.error('Set ADMIN_EMAIL and ADMIN_PASSWORD (run ./scripts/init-env.sh).');
  process.exit(1);
}
const base = new URL(process.env.BASE_URL || 'http://127.0.0.1:8080/');
assert(['localhost', '127.0.0.1', '[::1]'].includes(base.hostname), 'Use a local test database.');
const errors = [];
const title = 'Neighbourhood priorities';
const email = randomUUID() + '@example.com';
const desktop = { width: 1366, height: 900 };
const mobile = { width: 390, height: 844 };

function observe(page) {
  page.setDefaultTimeout(10000);
  page.on('pageerror', (e) => errors.push(e.message));
  // Includes scripts blocked by the Content-Security-Policy.
  page.on('console', (message) => {
    if (message.type() === 'error') errors.push(message.text());
  });
  page.on('response', (response) => {
    if (response.status() >= 400) errors.push(response.status() + ' ' + new URL(response.url()).pathname);
  });
}

async function checkPage(page, name) {
  await page.evaluate(() => document.fonts.ready);
  assert.equal(
    await page.evaluate(() => document.documentElement.scrollWidth > innerWidth),
    false,
    name + ' overflow'
  );
  const violations = await page.evaluate(async () => {
    const results = await axe.run({
      runOnly: {
        type: 'tag',
        values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'],
      },
    });
    return results.violations.map((v) => [v.id, v.nodes.map((n) => n.target)]);
  });
  assert.deepEqual(violations, [], name);
  console.log('ok - ' + name);
}

async function clickAndLoad(page, locator) {
  await Promise.all([page.waitForEvent('domcontentloaded'), locator.click()]);
}

async function createSurvey(page) {
  await page.goto(new URL('login.php', base).href);
  await checkPage(page, 'Sign in');
  await page.fill('#email', process.env.ADMIN_EMAIL);
  await page.fill('#password', process.env.ADMIN_PASSWORD);
  await page.click('#login-form button[type=submit]');
  await page.waitForSelector('#gallery');
  await checkPage(page, 'Overview');

  await page.setViewportSize({ width: 320, height: 780 });
  await page.waitForSelector('#toggle-nav[aria-expanded=false]');
  await page.focus('#toggle-nav');
  await page.keyboard.press('Enter');
  await page.waitForSelector('#close-nav');
  assert.equal(await page.evaluate(() => document.activeElement.id), 'close-nav');
  await page.keyboard.press('Escape');
  assert.equal(await page.evaluate(() => document.activeElement.id), 'toggle-nav');
  await checkPage(page, 'Mobile navigation');
  await page.setViewportSize(desktop);
  await page.click('#rail a[href$=users]');
  await page.waitForSelector('#member-role');
  await page.selectOption('#member-role', { label: 'Administrator' });
  assert((await page.locator('#list tbody .role').count()) > 0);
  await checkPage(page, 'User management');
  await page.click('#rail a[href$=overview]');
  await page.click('.page-heading a');
  assert.equal(await page.inputValue('#audience'), 'members');
  assert(await page.isChecked('input:checked[name=private_results]'));
  await page.selectOption('#audience', 'invite');
  assert(await page.isDisabled('input:checked[name=one_response]'));
  await page.selectOption('#audience', 'public');
  await page.check('#verify-email');
  assert(await page.isDisabled('input:checked[name=one_response]'));
  await page.uncheck('#verify-email');
  await page.uncheck('input[type=checkbox][name=private_results]');
  await page.fill('#survey-name', title);
  await page.fill('#intro', 'Help us decide what to fund next.');
  assert(await page.isChecked('input[name=one_response][type=checkbox]'));
  const hasCovers = await page.locator('.picker').count();
  if (hasCovers) await page.click('.picker label[title=Lagoon]');
  await checkPage(page, 'Survey settings');
  await page.click('#manage_survey .btn-primary');
  await page.waitForSelector('[data-tool=add]');
  const id = new URL(page.url()).searchParams.get('id');

  const questions = [
    ['quadratic_voting', 'How should we invest next year?'],
    ['radio_opt', 'Which project should start first?'],
    ['textfield_s', 'What would make your neighbourhood a better place to live?'],
    ['check_opt', 'Which projects would you volunteer for?'],
    ['likert_opt', 'I feel involved in local decisions.'],
  ];
  for (const [type, text] of questions) {
    await page.click('[data-tool=add]');
    await page.fill('#prompt', text);
    await page.selectOption('#type', type);
    if (['quadratic_voting', 'radio_opt', 'check_opt'].includes(type)) {
      await page.locator('#option-list input').nth(0).fill('Better cycle paths');
      await page.locator('#option-list input').nth(1).fill('Community gardens');
    }
    if (type === 'likert_opt') await page.check('input[name=is_required][type=checkbox]');
    if (type === 'quadratic_voting') {
      await page.fill('#budget', '5');
      await checkPage(page, 'Question editor');
    }
    await clickAndLoad(page, page.locator('#uni_modal #submit'));
  }

  assert.equal(await page.locator('.prompt').count(), questions.length);
  assert.equal(await page.locator('.prompt .required').count(), 1);
  await page.locator('.prompt [data-tool=edit]').last().click();
  assert(await page.isChecked('input[name=is_required][type=checkbox]'));
  assert.equal(await page.inputValue('#option-list input >> nth=0'), 'Strongly agree');
  await page.click('#uni_modal [data-dismiss]');
  await page.waitForSelector('#uni_modal', { state: 'hidden' });
  await page.click('[data-tool=rename]');
  await page.fill('.swal2-input', 'Community priorities');
  await clickAndLoad(page, page.locator('.swal2-confirm'));
  await checkPage(page, 'Builder');
  await page.click('.build-title a[href*=survey_preview]');
  await page.waitForSelector('.preview-bar');
  assert.equal(await page.locator('#manage-survey button[type=submit]').count(), 0);
  if (hasCovers) assert(await page.isVisible('.welcome .art-5'));
  await checkPage(page, 'Preview');
  await page.click('.preview-bar a');
  await page.click('#change-state');
  await clickAndLoad(page, page.locator('.swal2-confirm'));
  await page.click('[data-action=generate_public_survey_link]');
  await page.waitForSelector('#survey_link_modal.show');
  const first = await page.innerText('#survey_link');
  await page.click('#replace-link');
  await page.click('.swal2-confirm');
  await page.waitForFunction((old) => document.querySelector('#survey_link').innerText !== old, first);
  const link = await page.innerText('#survey_link');
  assert.equal(new URL(link).origin, base.origin);
  assert.equal(await page.getAttribute('#open-link', 'href'), link);
  await page.locator('#survey_link_modal [data-dismiss]').click();
  await page.waitForSelector('#survey_link_modal', { state: 'hidden' });
  await page.click('[data-modal*=invite]');
  await page.waitForSelector('#uni_modal.show');
  await checkPage(page, 'Invite by email');
  await page.click('#uni_modal [data-dismiss]');
  return { id, link };
}

async function respond(page, link) {
  await page.goto(link);
  assert.equal(page.url(), link); // can be copied from the address bar and passed on
  await page.reload();
  await checkPage(page, 'Public welcome');
  await page.click('.welcome a');
  await page.fill('#user_name', 'Alex Lee');
  await page.fill('#user_email', email);
  await checkPage(page, 'Respondent details');
  await page.click('#survey-form button');
  await page.waitForSelector('.vote');
  await checkPage(page, 'Mobile questionnaire');

  const plus = page.locator('.vote [data-step="1"]').first();
  const minus = page.locator('.vote [data-step="-1"]').nth(1);
  await plus.click();
  await plus.click();
  assert(await plus.isDisabled());
  await minus.click();
  assert.equal(await page.innerText('.balance strong'), '0 of 5 credits left');
  await page.locator('.vote [data-step="1"]').nth(1).click();
  assert.equal(await page.innerText('.balance strong'), '1 of 5 credits left');
  await page.click('#review-answers');
  assert.equal(await page.evaluate(() => document.activeElement.type), 'radio');
  await page.keyboard.press('Space');
  await page.fill('textarea', 'More shaded seating near the park.');
  await page.locator('input[type=checkbox]').last().check();

  // Unsent answers survive a reload.
  await page.reload();
  assert(await page.isVisible('#draft-restored'));
  assert.equal(await page.innerText('.balance strong'), '1 of 5 credits left');
  assert.equal(await page.locator('.vote output').first().innerText(), '+2');
  assert.equal(await page.inputValue('textarea'), 'More shaded seating near the park.');
  assert.equal(await page.innerText('#answered'), '4 of 5 answered');

  await page.click('#manage-survey button[type=submit]');
  assert.match(await page.innerText('#submission-error'), /highlighted required question/);
  assert.equal(await page.locator('.needs-answer').count(), 1);
  await checkPage(page, 'Missing required answer');
  await page.locator('.prompt').last().locator('input').first().check();
  assert.equal(await page.locator('.needs-answer').count(), 0);
  assert.equal(await page.innerText('#answered'), '5 of 5 answered');
  assert(await page.isHidden('#review-answers'));
  await page.click('#cancel-response');
  await page.click('.swal2-cancel');
  await page.waitForSelector('.swal2-container', { state: 'detached' });
  assert.equal(await page.inputValue('textarea'), 'More shaded seating near the park.');
  await page.click('#manage-survey button[type=submit]');
  await page.waitForURL('**/survey_confirmation.php?receipt=*');
  assert.equal(await page.innerText('h1'), 'Thank you!');
  assert(!page.url().includes('surveyuuid'));
  await checkPage(page, 'Confirmation');
  await page.goto(link);
  assert.equal(await page.innerText('.welcome a.btn'), 'View confirmation');
}

async function checkNativePost(browser) {
  const page = await browser.newPage({ javaScriptEnabled: false });
  await page.goto(new URL('login.php', base).href);
  await page.fill('#email', 'native@example.com');
  await page.fill('#password', 'synthetic-test-value');
  const request = page.waitForRequest((r) => r.isNavigationRequest());
  await page.click('button[type=submit]');
  assert.equal((await request).method(), 'POST');
  assert.equal(new URL((await request).url()).search, '');
  await page.waitForSelector('text=Nothing was submitted');
  await page.close();
  console.log('ok - native fallback does not put form fields in the URL');
}

async function sharedBrowser(browser, admin, id, link) {
  const context = await browser.newContext({ viewport: mobile });
  const tabs = [await context.newPage(), await context.newPage()];
  const expected = [];
  for (const order of [[0, 1], [1, 0]]) {
    // Open both details forms before registration. A cookie belongs to both tabs.
    for (const tab of tabs) {
      await tab.goto(link);
      await tab.locator((await tab.locator('.another').count()) ? '.another' : '.welcome a.btn').click();
      await tab.waitForSelector('#user_name');
    }
    for (const tab of tabs) {
      const n = expected.length + 1;
      const address = randomUUID() + '@example.com';
      expected.push([address, 'Comment ' + n]);
      await tab.fill('#user_name', 'Person ' + n);
      await tab.fill('#user_email', address);
      await tab.click('#survey-form button');
      await tab.waitForSelector('#manage-survey');
      await tab.fill('textarea', 'Comment ' + n);
      await tab.locator('.prompt').last().locator('input').first().check();
      await tab.reload();
      assert.equal(await tab.inputValue('textarea'), 'Comment ' + n);
    }
    for (const i of order) {
      await tabs[i].click('#manage-survey button[type=submit]');
      await tabs[i].waitForURL('**/survey_confirmation.php?receipt=*');
    }
    assert.notEqual(tabs[0].url(), tabs[1].url());
    for (const tab of tabs) {
      await tab.reload();
      assert.equal(await tab.innerText('h1'), 'Thank you!');
    }
  }
  const response = await admin.request.post(new URL('survey_export.php?id=' + id + '&layout=responses', base).href, {
    form: { identified: '1', csrf_token: await admin.locator('meta[name=csrf-token]').getAttribute('content') }
  });
  const rows = (await response.text()).split('\n');
  for (const [address, comment] of expected) {
    const matches = rows.filter((row) => row.includes(address));
    assert.equal(matches.length, 1);
    assert(matches[0].includes(comment));
  }
  await context.close();
  console.log('ok - two tabs preserve both respondents, answers and receipts in either order');
}

(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || undefined });
  try {
    await checkNativePost(browser);
    const admin = await browser.newPage({ viewport: desktop });
    const respondent = await browser.newPage({ viewport: mobile });
    observe(admin);
    observe(respondent);
    // Added by the browser itself: the site's Content-Security-Policy refuses injected script tags.
    for (const page of [admin, respondent]) {
      await page.addInitScript({ path: require.resolve('axe-core/axe.min.js') });
    }
    const { id, link } = await createSurvey(admin);
    await respond(respondent, link);
    await admin.goto(new URL('index.php?page=survey_results&id=' + id, base).href);
    await checkPage(admin, 'Survey report');
    assert.match(await admin.innerText('.report'), /1 respondent/);
    assert.match(await admin.innerText('.report'), /2 votes/);
    assert.match(await admin.innerText('.report'), /More shaded seating/);
    assert.match(await admin.innerText('.report'), /\+2 net/);
    for (const layout of ['One row per response', 'One row per answer']) {
      await admin.click('#export');
      const [download] = await Promise.all([
        admin.waitForEvent('download'),
        admin.click(`.dropdown-menu a:text-is("${layout}")`),
      ]);
      assert.equal(await download.failure(), null);
    }
    await sharedBrowser(browser, admin, id, link);
    await admin.click('a[href*=audit_log][class=another]');
    await checkPage(admin, 'Audit log');
    assert.match(await admin.innerText('main'), /Export identified responses/);
    await admin.click('.profile');
    await admin.click('[data-modal*=account]');
    await admin.waitForSelector('#profile-email');
    assert(await admin.isHidden('#profile-current'));
    await admin.fill('#profile-password', 'something-new');
    assert(await admin.isVisible('#profile-current'));
    await admin.fill('#profile-current', 'not-the-password');
    await checkPage(admin, 'My account');
    await admin.click('#uni_modal #submit');
    await admin.waitForSelector('#uni_modal [role=alert]:not(:empty)');
    assert.match(await admin.innerText('#uni_modal [role=alert]'), /current password is not correct/);
    // Changing the password (here to the same one) keeps this session signed in.
    await admin.fill('#profile-password', process.env.ADMIN_PASSWORD);
    await admin.fill('#profile-current', process.env.ADMIN_PASSWORD);
    await clickAndLoad(admin, admin.locator('#uni_modal #submit'));
    await admin.click('.profile');
    await admin.click('form[action*=logout] button');
    await admin.waitForSelector('#login-form');
    await admin.goto(new URL('forgot.php', base).href);
    await checkPage(admin, 'Password help');
    assert.deepEqual(errors, []);
    console.log('Passed survey lifecycle and CSV download.');
  } finally {
    await browser.close();
  }
})();
