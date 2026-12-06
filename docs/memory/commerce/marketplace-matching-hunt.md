---
name: marketplace-matching-hunt
description: Bug hunt of the marketplace bulk matching (#13333): read ceiling and stale run, Remove match and sure, code search case, suggestions of gone products, bulk accept message
---

## Which hunt read the bulk matching?
- A coordinator's hunt (2026-12-04, #13333) over `remote_products.php`, `product_matches.php`, the catalogue actions of `marketplace_products.php`, `assets/js/marketplace_products.js` and the n11 catalogue read. The start file is `marketplace-bulk-matching.md`; this file holds only the hunt.

## What did it fix?
- The read's page ceiling (2000 pages, `mp_remote_products_page_allowed()`) answered "not done, next 2000", so the screen asked again for ever with no page read. Now it is an error: "The read stopped after {var:1} pages: {var:2} did not say the list had ended."
- A "Continue reading" whose run is more than a day old or from the future took a new run but kept its page, so the end of the read deleted the rows of the earlier pages. `mp_remote_products_read_start()` now starts such a read again from page 0.
- Remove match (`mp_remote_products_unmatch()`) left the row's suggestion sure, so "Accept all sure" matched the removed pair again. The row keeps its suggestion for a single Accept, with `suggestion_sure` 0.
- The search box's code compared byte for byte (`utf8mb4_bin`); `mp_remote_products_search_sql()` names `utf8mb4_unicode_ci` for it, as the shop view does.
- A suggestion whose shop product was deleted or binned stayed under Suggested and in the sure count. `mp_remote_products_suggestion_live_sql()` puts such a row under Unmatched; the list draws a suggestion only with a live product (`mp_remote_products_shop_rows($ids, true)`). A matched binned product is still drawn.
- Accepting many reloaded before its "N could not be matched" message showed; the script keeps it in `sessionStorage` (`mpp-flash`) and shows it once after the reload.

## What was read and found clean?
- One shop product to one code: the map's `idx_pair` and the checks in `mp_remote_products_accept()` and `mp_matches_set_code()`; other rows lose a suggestion once its product is taken.
- Codes are trimmed on both sides; twins by case or Turkish letters stay apart (`mp_remote_products_same_code()`); Trendyol's own code is the first barcode, none refused with its message.
- Paging clamps page and fixes 40 a page; LIKE wildcards are escaped (`escape_like()`); Not sold here and Undo keep the suggestion.
- n11's last page: its flag, an empty page or the page count.

Related: docs/memory/commerce/marketplace-bulk-matching.md, docs/memory/workflow/bug-hunt.md
