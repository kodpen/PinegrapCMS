---
name: ga-cookieless-measurement
description: Google Analytics measures visitors who refuse statistics cookies without cookies, behind a switch off by default (config_text ga_cookieless, PR #14688): pg_ga_tag_runs(), the notice row
module: google_analytics
---

## What does the switch do?
- Connections › Google Analytics, "Connection details": "Measure visitors who refuse cookies, without cookies" under "Website Analytics URL", saved by the form's Save. Off by default; an upgrade changes nothing (`workflow/decisions-made-product-194.md`).
- While on, a visitor who refused statistics (or has not answered) gets the software's Google tag unheld: it runs under the Consent Mode default `analytics_storage` denied at the top of `<head>` (`cookie-consent-notice.md`), sets and reads no cookie, and Google gets pings without an identifier (the IP address and browser details travel).
- It acts only while Google Analytics is on with a valid tag ID and the cookie notice is on (`pg_ga_cookieless_active()`). With the notice off the switch is disabled, with "The cookie notice is off: Google Analytics runs for every visitor." and a link to Cookie consent; a Save leaves the stored answer (`pg_ga_cookieless_change()`).
- Before PR #14688 a refusing visitor sent Google nothing.

## Where is it stored and read?
- `config_text` row `ga_cookieless` ('1' on, no row off), read by `pg_ga_cookieless()` (`includes/fn/google_analytics.php`); no `config` column. Turning it writes an activity log line.

## When is the tag unheld?
- `get_page_content.php` holds it unless the pure `pg_ga_tag_runs($allowed, $cookieless, $has_default)`: allowed, or the switch acts and the page gets the default (`pg_consent_default_reaches()`: not editing, no crawler or background render, a `<head>` before the last `</body>`). A page without `<head>` keeps the hold: with no default the tag would run as granted.
- The receipt's purchase event goes with the tag; it names no person (`workflow/decisions-made-product-87.md`).
- Accept: `pg_consent.js` sends `consent update` granted, GA sets `_ga` with no reload; a withdrawal reloads and deletes `_ga*`.
- Only the software's own tag; a pasted tag, the site's visitor records and the anonymous counts are untouched.

## What does the visitor and the panel see?
- The notice's Google Analytics row (`pg_consent_ga_purpose()`) adds "If you refuse, Google Analytics still gets a measurement without cookies: your IP address and browser details reach Google, no cookie is set." (a key of `pg_consent_ui_keys()`).
- Status on the page: "Visitors who refuse": "Measured without cookies" or "Not measured" (the notice text while the notice is off), shown while the tag is on.
- Site Settings › Visitors and privacy, the Visitor tracking row's line adds "· without cookies on refusal" (`pg_privacy_fold_tracking()`).
- Its Cookie consent help (`pg_privacy_cookie_consent_help()`): while the switch acts, only the Google Analytics cookies wait for consent, plus "Google Analytics also measures visitors who refuse, without cookies: their IP address and browser details reach Google." and a "Manage in Connections" link; else the old text. Before PR #14770 it always said GA starts only after consent.
- Privacy centre › Data inventory, Google Analytics' transfers row (and PDF) adds "Also measures the visitors who refuse cookies, without cookies" (`note` of `pg_privacy_transfers()`, set in `pg_privacy_transfers_live()`).
- That row stands while the tag is on, with or without a Google account for the figures (`pg_privacy_transfers_live()`); before PR #14688 a site with the tag and no account listed no transfer.

## Where are the tests?
- `tests/consent_test.php` (`pg_ga_tag_runs()`, the default's place, the page, the notice row), `tests/connections_google_analytics_test.php` (the save, the lines), `tests/settings_privacy_test.php` (the consent help).

Related: docs/memory/platform/cookie-consent-notice.md, docs/memory/platform/cookie-consent-new-cookies.md, docs/memory/ui/connections-google-analytics-page.md, docs/memory/core/privacy-centre.md
