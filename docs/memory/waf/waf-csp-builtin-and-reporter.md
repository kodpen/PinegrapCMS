---
name: waf-csp-builtin-and-reporter
description: Built-in CSP policy (learning mode), waf_csp_policy() allowlist rule for new panel external resources, standalone csp_report.php collector and its storage.
---

## What is the built-in CSP?
- Written to LEARN: inline code and `'unsafe-eval'` are allowed, the software's own CDNs (jsDelivr, jQuery, Google Fonts, Cloudflare beacons, and `api.openverse.org` in connect-src for the Artifact Canvas's free photo search, `ui/image-editor-openverse.md`; DataTables' CDN left the list with TD14a, the panel loads no DataTables from it) are listed, every other third party is a violation.
- If you add a new external resource to the panel, ALSO add it to `waf_csp_policy()`, or every panel page generates reports.
- An operator policy replaces the built-in entirely; `waf_csp_policy_finish()` folds every control character to a space and adds `report-uri` unless the policy has a `report-uri` or `report-to` directive (a directive name only: a source like `https://report-uri.com` does not count).

## How does the collector `csp_report.php` work?
- It is standalone: no init / DB / session, only waf.php; 16 KB body, GET 405, returns 204.
- `waf_csp_report_parse()` reads both shapes: `application/csp-report` (one report under `csp-report`) and the Reporting API's `application/reports+json` (a list; only `csp-violation` items, camelCase keys under `body`, at most 20 a body).
- Aggregates into a file on the (origin, directive, path) triple: `data/temp/csp_reports.json`, 500 records / 14 days.
- It does not pass through the router, so it does not enter the sensitive rate limit; if it did, a violating page would make the visitor's next POST get 429.
- It is NOT written to `waf_log`: a per-visitor row cap would push real events out.

Related: docs/memory/waf/waf-security-headers-hsts.md

## In what order are the reports kept and listed?
- `waf_csp_report_compare()`: most reported first, the most recently seen (`l`) first among equal counts, so the 500-group cap and the screen's first 100 cut the oldest groups, not the newest violations; the screen notes "Showing 100 of N groups" when it cuts (#5856).
