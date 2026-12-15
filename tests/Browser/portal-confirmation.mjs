// Browser driver for tests/Feature/PortalConfirmationBrowserTest.php (Tactic 11, FA-TC04/05).
// Drives a real Chromium-based browser (the installed Chrome or Edge) through the supplier
// portal and reports what it observed as JSON. All assertions are made by the PHPUnit test,
// which also checks the database and the server-side request log.
//
// Usage: node tests/Browser/portal-confirmation.mjs '<json config>'
import { chromium } from 'playwright-core';

const config = JSON.parse(process.argv[2]);
const origin = new URL(config.baseUrl).origin;
const report = { login: null, scenarios: {} };

const browser = await chromium.launch({ executablePath: config.browserPath, headless: true });
try {
    const page = await browser.newPage();
    page.setDefaultTimeout(10000);

    // Every request the page sends to the application, in order.
    const requests = [];
    page.on('request', request => {
        if (request.url().startsWith(origin)) requests.push({ method: request.method(), url: request.url() });
    });
    const since = mark => requests.slice(mark);
    const posts = (list, path) => list.filter(r => r.method === 'POST' && new URL(r.url).pathname === path).length;

    // Sign in through the real login form.
    await page.goto(`${config.baseUrl}/login`);
    await page.fill('input[name=email]', config.email);
    await page.fill('input[name=password]', config.password);
    await Promise.all([page.waitForURL(url => url.pathname === '/portal/orders'), page.click('form[action$="/login"] button')]);
    report.login = new URL(page.url()).pathname;

    const dialog = page.locator('dialog:has(#confirm-message)');
    const openDialog = async (button) => {
        await page.getByRole('button', { name: button, exact: true }).click();
        await dialog.waitFor({ state: 'visible' });
        return {
            open: await dialog.evaluate(d => d.open),
            modal: await dialog.evaluate(d => d.matches(':modal')),
            message: (await dialog.locator('#confirm-message').textContent()).trim(),
        };
    };
    // Waits after a cancelled dialog: a submission is dispatched synchronously when the
    // dialog closes, so any request would already be visible; the pause also catches late ones.
    const settle = () => page.waitForTimeout(1500);

    for (const scenario of config.scenarios) {
        const button = scenario.decision === 'accept' ? 'Accept order' : 'Decline order';
        const field = scenario.decision === 'accept' ? '#supplier_note' : '#reason';
        const result = { attempts: [] };
        report.scenarios[scenario.name] = result;
        try {
            await page.goto(scenario.url);
            await page.fill(field, scenario.text);
            result.startUrl = page.url();

            for (const how of scenario.cancelWith) {
                const mark = requests.length;
                const shown = await openDialog(button);
                if (how === 'button') await dialog.locator('button[value=cancel]').click();
                else await page.keyboard.press('Escape');
                await dialog.waitFor({ state: 'hidden' });
                await settle();
                result.attempts.push({
                    how, ...shown,
                    openAfter: await dialog.evaluate(d => d.open),
                    requests: since(mark),
                    url: page.url(),
                    fieldValue: (await page.locator(field).count()) ? await page.inputValue(field) : null,
                    actionStillAvailable: await page.getByRole('button', { name: button, exact: true }).isVisible(),
                });
            }

            if (scenario.confirm) {
                const mark = requests.length;
                const shown = await openDialog(button);
                await Promise.all([
                    page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === scenario.actionPath),
                    dialog.locator('button[value=ok]').click(),
                ]);
                await page.waitForLoadState('load');
                await settle(); // catch any duplicate submission
                result.confirmed = {
                    ...shown,
                    posts: posts(since(mark), scenario.actionPath),
                    requests: since(mark),
                    url: page.url(),
                    body: (await page.locator('body').innerText()).replace(/\s+/g, ' '),
                };
            }
        } catch (error) {
            // Recorded instead of thrown, so the PHPUnit assertions report what went wrong.
            result.error = String(error.message).split('\n')[0];
        }
    }
} finally {
    await browser.close();
}

process.stdout.write(JSON.stringify(report));
