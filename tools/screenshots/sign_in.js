/**
 * Pinegrap - Enterprise Website Platform
 *
 * Signs a Playwright page in to the panel of a sandbox instance
 * (tools/setup_sandbox.sh). Shared by the scripts of this folder, by
 * tools/prototype_speed/measure.js and by tests/js/sketch_feel.js.
 *
 * The account is named by its e-mail address, which a sign-in page takes
 * whether its field is a text or an e-mail field. The button is whichever
 * submit control the form has: a site's own layout can draw an <input>, the
 * shipped ones draw a <button>.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

'use strict';

const SANDBOX_USER = 'admin@example.test';
const SANDBOX_PASSWORD = 'Sandbox-Only-2026';

/**
 * @param {import('playwright').Page} page
 * @param {string} base      the instance's address, without a slash at its end
 * @param {string} [user]     e-mail address or username
 * @param {string} [password]
 */
async function signIn(page, base, user = SANDBOX_USER, password = SANDBOX_PASSWORD) {
    await page.goto(base + '/pinegrap/', { waitUntil: 'domcontentloaded' });

    const form = page.locator('form:has(input[name="email"]):has(input[name="password"])').first();
    await form.locator('input[name="email"]').fill(user);
    await form.locator('input[name="password"]').fill(password);

    // The browser would hold back a form with a value it refuses, and the
    // wait for the next page would only end in a timeout.
    const refused = await form.evaluate(f => Array.from(f.elements)
        .filter(e => e.willValidate && !e.checkValidity())
        .map(e => e.name + ': ' + e.validationMessage).join('; '));
    if (refused) {
        throw new Error('The sign-in form at ' + page.url() + ' refuses ' + user + ' (' + refused + ')');
    }

    await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        form.locator('button[type="submit"], input[type="submit"]').first().click()
    ]);

    if (await page.$('input[name="password"]')) {
        throw new Error('Sign-in failed for ' + user + ' at ' + page.url());
    }
}

module.exports = { signIn, SANDBOX_USER, SANDBOX_PASSWORD };
