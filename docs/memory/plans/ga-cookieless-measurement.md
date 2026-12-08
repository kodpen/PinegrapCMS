---
name: ga-cookieless-measurement
description: Plan (owner 2026-12-08): a switch, off by default, that lets Google Analytics measure a visitor who refused statistics cookies without cookies (Google's advanced consent mode); one step, GC1
---

## What is asked?
- Owner (2026-12-08, `workflow/decisions-made-product-194.md`): a site may let Google Analytics count the visitors who refuse statistics cookies, without cookies. Off by default; the site turns it on itself and is told what goes to Google.
- Today a refusing visitor's Google tag is held and nothing reaches Google (`platform/cookie-consent-new-cookies.md`).
- Google's advanced consent mode: under `analytics_storage` denied the tag sets and reads no cookie and sends pings without an identifier. The denied default is already queued at the top of `<head>` (`platform/cookie-consent-notice.md`), so the step only stops holding the tag.

## GC1 (M): the switch and the unheld tag
- Storage: a `config_text` row `ga_cookieless`, read by `pg_ga_cookieless()` in `includes/fn/google_analytics.php`; no column (`data/config-table-no-varchar.md`).
- `get_page_content.php` holds the tag as today unless a pure `pg_ga_tag_runs($allowed, $cookieless, $has_default)` says it runs: allowed, or the switch on and the page gets the consent default (`pg_consent_mode_position()`). A page without `<head>` keeps the hold: with no default the tag would run as granted.
- Accept: the existing `consent update` turns cookies on, no reload. A withdrawal: the existing reload and `_ga*` deletion.
- The receipt's purchase event goes with the unheld tag: it names no person, as the server-side events of `workflow/decisions-made-product-87.md`.
- The notice, while the switch is on, says under the statistics category's Google Analytics row: "If you refuse, Google Analytics still gets a measurement without cookies: your IP address and browser details reach Google, no cookie is set." A key of `pg_consent_ui_keys()`.
- The Privacy centre's inventory row of Google Analytics names it too (`core/privacy-centre.md`). Turning the switch writes an activity log line.
- Tests, red first: `pg_ga_tag_runs()` in every combination, the page output, the notice row, the save (`tests/consent_test.php`, `tests/connections_google_analytics_test.php`).
- Sandbox, as no test reaches the browser: switch on and statistics refused, the request to Google shows analytics denied (`gcs`) and no `_ga` cookie is set; after Accept `_ga` appears; switch off, nothing is asked of Google.

## How is the screen put together?
- Connections › Google Analytics, form "Connection details", under "Website Analytics URL": one more `pg-switch` row, the markup of "Enable Google Analytics" above it, saved by the form's Save. No new card, button or dialog.
- Label: "Measure visitors who refuse cookies, without cookies".
- Help: "A visitor who refuses statistics cookies is still measured: Google Analytics loads and sets no cookie, and the visitor's IP address, browser and screen size reach Google. Check that your privacy rules allow it; while it is off nothing goes to Google until the visitor accepts."
- Cookie notice off: the switch is disabled, with "The cookie notice is off: Google Analytics runs for every visitor." and a link to Site Settings › Visitors and privacy › Cookie consent.
- "Status" on the page gains "Visitors who refuse: measured without cookies" or "not measured". The Visitor tracking row's line in Site Settings adds "· without cookies on refusal" while it is on.

## What does the step keep?
- Default off; an upgrade changes no running site. It acts only while Google Analytics is on with a valid tag and the cookie notice is on.
- Only the software's own tag: one the site pastes itself is its author's. The site's own visitor records and the anonymous counts are untouched.
- Memory: `platform/ga-cookieless-measurement.md`, written by the step; the same PR deletes this plan. No `[NEW]` line. User documentation is the architect's, after the landing.
- Claim as `[plan:ga-cookieless-measurement] GC1 — the switch and the unheld tag`.
