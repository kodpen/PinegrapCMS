// Shared helpers for the sandbox screenshot scripts.
const path = require('path');

const BASE = 'http://127.0.0.1:8000';
// The firewall blocks HeadlessChrome and Playwright user agents; a desktop
// Chrome one keeps the panel reachable once the WAF is on.
const UA = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36';
const STATE = path.join(__dirname, 'state.json');

async function visible(page, sel) {
  const el = await page.$(sel);
  return el && await el.isVisible().catch(() => false) ? el : null;
}

// Cookie banner, toasts and the editor's "open in another tab" lock.
async function dismissBanners(page) {
  for (const sel of ['[data-pg-cc="reject"]', '.pg-cc-x']) {
    const el = await visible(page, sel);
    if (el) { await el.click().catch(() => {}); await page.waitForTimeout(300); break; }
  }
}

async function takeOver(page) {
  for (let i = 0; i < 3; i++) {
    const modal = await visible(page, '#sd-locked-takeover');
    if (modal) { await modal.click().catch(() => {}); await page.waitForTimeout(1500); continue; }
    const bar = await visible(page, '#sd-vm-takeover');
    if (bar) { await bar.click().catch(() => {}); await page.waitForTimeout(1500); continue; }
    break;
  }
}

// Closes the editor's toasts (save notices, page warnings).
async function closeToasts(page) {
  await page.evaluate(() => {
    document.querySelectorAll('.toast .btn-close, .pg-toast .btn-close, .sd-toast-close, [data-bs-dismiss="toast"]').forEach(b => { try { b.click(); } catch (e) {} });
    document.querySelectorAll('.toast, .pg-toast, .sd-toast, .toast-container').forEach(t => { t.style.display = 'none'; });
  }).catch(() => {});
}

// This container cannot reach the CDNs the site's designs link to, so the
// same files are answered from the copies that ship in the repository.
const ROOT = '/root/sb/PinegrapCMS/pinegrap';
const CDN_MAP = [
  [/bootstrap@5\.3\.8\/dist\/css\/bootstrap\.min\.css/, ROOT + '/assets/lib/bootstrap-5.3.8/css/bootstrap.min.css', 'text/css'],
  [/bootstrap@5\.3\.8\/dist\/css\/bootstrap\.min\.css\.map/, null, null],
  [/bootstrap@5\.3\.8\/dist\/js\/bootstrap\.bundle\.min\.js/, ROOT + '/assets/lib/bootstrap-5.3.8/js/bootstrap.bundle.min.js', 'application/javascript'],
  [/bootstrap-icons@1\.13\.1\/font\/bootstrap-icons\.min\.css/, ROOT + '/assets/fonts/bootstrap-icons/bootstrap-icons.min.css', 'text/css'],
  [/bootstrap-icons@1\.13\.1\/font\/fonts\/bootstrap-icons\.woff2/, ROOT + '/assets/fonts/bootstrap-icons/fonts/bootstrap-icons.woff2', 'font/woff2'],
  [/bootstrap-icons@1\.13\.1\/font\/fonts\/bootstrap-icons\.woff(\?|$)/, ROOT + '/assets/fonts/bootstrap-icons/fonts/bootstrap-icons.woff', 'font/woff'],
];
const missed = new Set();
async function routeCdn(context) {
  await context.route(/^https:\/\/(cdn\.jsdelivr\.net|fonts\.googleapis\.com|fonts\.gstatic\.com|cdnjs\.cloudflare\.com|code\.jquery\.com|unpkg\.com)\//, async (route) => {
    const url = route.request().url();
    for (const [re, file, type] of CDN_MAP) {
      if (re.test(url)) {
        if (!file) return route.fulfill({ status: 404, body: '' });
        return route.fulfill({ path: file, contentType: type, headers: { 'Access-Control-Allow-Origin': '*' } });
      }
    }
    missed.add(url.slice(0, 140));
    return route.fulfill({ status: 404, body: '' });
  });
}
function missedCdn() { return Array.from(missed); }

// Leaves the page so its pagehide handler releases the editor lock.
async function leave(page) {
  await page.goto('about:blank').catch(() => {});
  await page.waitForTimeout(600);
}

module.exports = { BASE, UA, STATE, visible, dismissBanners, takeOver, closeToasts, leave, routeCdn, missedCdn };
