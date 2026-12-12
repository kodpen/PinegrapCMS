---
name: content-import-hunt
description: Bug hunt of the content import (2026-12-12, #15156): what was fixed, what read clean and what was left, for the next hunt of the area
module: importers
---

## What did the hunt of 2026-12-12 cover?
- The framework (`includes/fn/importers.php`), `import.php`, the WordPress, WooCommerce and Shopify readers, the record, comment, file, page, contact and redirect writers, media fetch, report, CSV download and undo. ZIP import, product import sheets, the user writer and the Squarespace, Webflow and Wix readers had hunts of their own and were only skimmed.
- Tests: `tests/content_import_hunt_test.php`.

## What was fixed?
- A record's redirect led from the host's root (`/blog/x`): on a site installed at `/cms/` it left the site. It now has `PATH` in front (`import-redirects.md`).
- A record shown at its old address got a Skipped redirect line "This link would send visitors to its own address"; it now gets none, as a page at its old name (`import-redirects.md`).
- An attachment whose file an earlier import fetched (a Posts export, then a Media export) was made with that file's id, so undoing the second import deleted pictures of the first one's records (`import-media.md`).
- "Stop and undo" and a run whose kept upload was lost dropped the skipped and failed lines gathered so far (`import-framework.md`).
- A multisite subsite was keyed by the network's host: subsites number posts from 1, so a second subsite's export skipped most posts as imported already (`import-wordpress.md`). An export imported before the fix has the network's keys; its subsite re-uploaded now makes its posts again.

## What read clean?
- Prices: every reader takes `pg_products_import_price_cents()`; Wix's percent discount goes through `pg_percent_off()`; no `(int)` on a decimal amount.
- Untrusted files: the WXR is read with `LIBXML_NONET`, no entity expansion; media go through `pg_curl_run()` with `check_address`, the upload cap and `pg_file_store_upload()`; report, dry-run lines and mapping labels are escaped with `h()`; the redirects CSV is `pg_short_link_csv()`.
- The run lock, cursor file written by rename, the writer answer shape, skip by source key, undo newest first with kept rows, the 30-day sweep and the 7-day discard.
- WooCommerce variations read with their parent wherever they stand in the file; Shopify rows grouped by handle across requests.

## What was left?
- Contact groups an import made for tags stay after undo (empty groups); consent log rows of an undone contact stay. Not changed: whether undo removes them is a product question nobody has asked.
- The page writer brings a private or password-protected WordPress page in as a draft page with its body; records of such posts are skipped. A draft is not shown, so it was left.
- A WXR carries no site time zone: a draft's local date is read as UTC.
