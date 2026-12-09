---
name: ga-cookieless-measurement
description: Google Analytics measures visitors who refuse statistics cookies without cookies, behind a switch off by default (config_text ga_cookieless, PR #14688): pg_ga_tag_runs(), the notice row
module: google_analytics
---

## What does the switch do?
- Connections › Google Analytics, "Connection details": "Measure visitors who refuse cookies, without cookies" under "Website Analytics URL", saved by the form's Save. Off by default; an upgrade changes nothing (`workflow/decisions-made-product-194.md`).
- While on, a visitor who refused statistics (or has not answered) gets the software's Google tag unheld: it runs under the Consent Mode default `analytics_storage` denied at the top of `<head>` (`cookie-consent-notice.md`), sets and reads no cookie, and Google gets pings without an identifier (the IP address and browser details travel).
- It acts only while Google Analytics is on with a valid tag ID and the cookie notice is on (`pg_ga_cookieless_active()`). With the notice off the switch is drawn disabled, with "The cookie notice is off: Google Analytics runs for every visitor." and a link to Site Settings › Visitors and privacy › Cookie consent; a Save then leaves the stored answer (`pg_ga_cookieless_change()`).
- Before PR #14688: the tag was always held until statistics were allowed; a refusing visitor sent Google nothing.

## Where is it stored and read?
- `config_text` row `ga_cookieless` ('1' on, no row off), read by `pg_ga_cookieless()` in `includes/fn/google_analytics.php`; no `config` column (`data/config-table-no-varchar.md`). Turning it writes an activity log line.

## When is the tag unheld?
- `get_page_content.php` holds it unless the pure `pg_ga_tag_runs($allowed, $cookieless, $has_default)`: allowed, or the switch acts and the page gets the default (`pg_consent_default_reaches()`: not while editing, not for a crawler or a background render, a `<head>` before the last `</body>`, `pg_consent_mode_default_lands()`). A page without `<head>` keeps the hold: with no default the tag would run as granted.
- The receipt's purchase event is part of the tag and goes with it: it names no person (`workflow/decisions-made-product-87.md`).
- Accept: `pg_consent.js` sends `consent update` granted, GA sets `_ga` with no reload. A withdrawal: the reload and `_ga*` deletion as before.
- Only the software's own tag. A tag the site pastes itself stays its author's; the site's own visitor records and the anonymous counts are untouched.

## What does the visitor and the panel see?
- The notice's Google Analytics row (`pg_consent_ga_purpose()`) adds "If you refuse, Google Analytics still gets a measurement without cookies: your IP address and browser details reach Google, no cookie is set." (a key of `pg_consent_ui_keys()`).
- Status on the page: "Visitors who refuse": "Measured without cookies" or "Not measured" (the notice text while the notice is off), shown while the tag is on.
- Site Settings › Visitors and privacy, the Visitor tracking row's line adds "· without cookies on refusal" (`pg_privacy_fold_tracking()`).
- Privacy centre › Data inventory, the transfers row of Google Analytics (and its PDF) adds "Also measures the visitors who refuse cookies, without cookies" (`note` of `pg_privacy_transfers()`, set in `pg_privacy_transfers_live()`).
- That row stands while the tag is on, whether or not a Google account is connected for the figures: `pg_privacy_transfers_live()` counts the tag as connected. Before PR #14688 the row read the account only, so a site with the tag and no account listed no transfer to Google.

## Where are the tests?
- `tests/consent_test.php` (`pg_ga_tag_runs()` in every combination, the default's place, the page output, the notice row) and `tests/connections_google_analytics_test.php` (the save, the lines).

Related: docs/memory/platform/cookie-consent-notice.md, docs/memory/platform/cookie-consent-new-cookies.md, docs/memory/ui/connections-google-analytics-page.md, docs/memory/core/privacy-centre.md
