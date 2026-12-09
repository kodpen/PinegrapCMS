---
name: bug-hunt-areas-ga-cookieless
description: Bug hunt of Google Analytics without cookies (2026-12-09, after PR #14688): what was read, the one fault fixed (the notice's _ga row for a tag ID that prints no tag), what was left
---

## What was read?
- `includes/fn/google_analytics.php` (the switch: `pg_ga_cookieless()`, `pg_ga_cookieless_acts()`, `pg_ga_tag_runs()`, `pg_ga_cookieless_change()`, the save and its log line).
- The tag in `get_page_content.php`: held unless `pg_ga_tag_runs()`; `pg_consent_default_reaches()` checks the same requests `pg_consent_inject()` serves (not editing, no crawler, no background render), and the tag placement never moves the `<head>` the default lands in.
- `includes/fn/consent.php`: the catalogue row, `pg_consent_ga_purpose()`, the revoke names, the Consent Mode default and update; `assets/js/pg_consent.js` sends the update before a reload or a start.
- Connections › Google Analytics: the save (the switch kept while the notice is off), the Status lines, the redirect after the save; the page cache is made old by the signed-in POST (`platform/page-cache-invalidation.md`).
- Privacy centre › Data inventory (screen and PDF), the Visitor tracking line of Site Settings › Visitors and privacy.

## What was fixed?
- The cookie notice listed `_ga, _ga_*` under Statistics for any non-empty stored Web Property ID, while `get_page_content.php` prints no tag for an ID `pg_ga_tag_id()` refuses (a Tag Manager `GTM-` ID saved before the check came in): visitors were asked to allow cookies nothing sets. `pg_consent_catalogue()` now asks `pg_ga_tag_prints()`, the same test as the page, the privacy centre and Site Settings.

## What was left, and why?
- The API's data inventory (`includes/api/resources/privacy.php`) does not carry the transfer's `note`; memory names only the screen and the PDF as its readers, so it is no fault.
- The receipt's purchase event goes with the unheld tag: decided (`decisions-made-product-87.md`).

Related: docs/memory/platform/ga-cookieless-measurement.md, docs/memory/workflow/bug-hunt.md
