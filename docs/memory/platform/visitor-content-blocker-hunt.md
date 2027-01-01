---
name: visitor-content-blocker-hunt
description: Bug hunt of a visitor or site owner whose browser blocks ads and trackers (uBlock Origin, AdGuard, Brave; 2027-01-01, PR #24236): what the filter lists meet, what was fixed, what read clean, what was left
module: captcha, privacy_settings_fold
---

## What does a content blocker do to a Pinegrap site?
- It refuses requests whose address looks like an advertisement, a tracker, a cookie notice, a social button or a pop-up, and hides elements by their id or class.
- Rule: nothing is renamed or disguised to get round it; the software works on, or says what is missing, when something is refused.

## Which of our names are on the lists?
- Tried 2027-01-01 with EasyList, EasyPrivacy, Fanboy's annoyances, cookie and social lists, AdGuard (base, tracking, social, annoyances, cookie notices, Turkish) and uBlock's own: **no address of the software is refused**, `pg_consent`, `pg_clicks`, `pg_vitals`, `edit_ad.php` included.
- Hidden: the id `cookie_consent` (Site Settings), the icon class `bi-share`, links that start with a share address (`twitter.com/intent/tweet?` and the like).
- Refused outside addresses: Google's tag, Cloudflare Web Analytics, `placehold.co` (sample pictures of templates).

## What was fixed?
- Site Settings › Visitors and privacy, Cookie consent: the switch "Ask visitors for cookie consent" was missing without a word. `pg_privacy_cookie_switch_hidden_note()` looks at the switch and says why.
- `software.open_dialog()` waited for the answer of a cookie notice a blocker hides: the press did nothing. It waits only for a notice that has a box (`frontend.src.js`, `.min.js`).
- "Map of places": "Show the map" opened a notice nobody sees. `noticeShown()` in `pg_map.js` looks after the press and the line says why there is no map.
- Turnstile or hCaptcha refused: an empty place, then "Please complete the spam check again" for ever. A line under the widget says so (`waf/form-captcha-providers.md`).

## What read clean?
- With the lists, and with every address refused that holds a word such as consent, track, click, social, chat or ad: 235 pages of the classic site and four templates, 324 panel screens, every settings category: no script error, no retry in 25 seconds.
- A product to the receipt (offline payment), a booking, the contact form, sign-in and My Account, the shipment tracking page.
- Read only: Stripe's fields say that they are unavailable; a held video keeps its own button; a page from the page cache fills its form also when `page_view.php` is refused.
- Visitors figures: a drawn page is counted on the server; the page cache's help says that a kept page is counted by a request of the browser.

## What was left?
- The `bi-share` icon is hidden: buttons with only that icon (the designer's Share prototype, a Workspace channel's sharing mark) stay usable, with a tooltip and no picture.
- A link to `#cookie-settings` does nothing where the notice is hidden or its script refused.
- No auto dialog opens by itself while a hidden notice is unanswered: it waits for consent.
- Not tried: a real blocker extension, Safari, Firefox's strict protection, a live payment, a form with a file, comments, calls in the Workspace.

## How is it walked?
- The npm package `@ghostery/adblocker` reads the lists: a Playwright route asks `engine.match()`, and `getCosmeticsFilters()` with the page's ids, classes and links gives the style sheet. A browser whose name says "Headless" counts as a crawler and gets no cookie notice: set a user agent.

Tests: `auto_dialog_script_test.php`, `visitor_without_scripts_test.php`, `captcha_test.php`, `settings_privacy_test.php`.

Related: docs/memory/platform/visitor-without-scripts-hunt.md, docs/memory/platform/cookie-consent-notice.md, docs/memory/ui/settings-privacy.md
