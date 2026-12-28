---
name: not-found-log-screen
description: The 404 log screen (view_not_found_log.php): rows and their state, the search in the stored form with the Turkish rule, wrapping cells, Create redirect
module: not_found_log
---

## What does the screen do?
- `view_not_found_log.php`, managers and up (redirects are short links), in the Pages menu after Create Short Link and as a view switcher beside the short link list.
- Rows: most requested first, search, who asked, sort. A server list (`includes/fn/not_found_log_list.php`, `pg_not_found_log_list_source()`): 100 rows, the rest as it scrolls, a heading sorts the whole log, the gate asked on every batch (`ui/log-and-explorer-links-paging.md`). The search is read in the stored form (`pg_short_link_name_from_address()`: `/ığdır` as shown, a pasted full address) and matched by `pg_list_search_where()` with the Turkish I/ı rule (#5792).
- The search box and `pg_not_found_log_search_input()` take up to 2048 characters, so a percent-encoded pasted address is read whole; the cut to 191 comes after (`pg_not_found_log_where()`).
- The address, its note and the referrer wrap in a bounded `div` (`table.chart` cells are `nowrap`; a long address pushed the counts off screen, #5791).
- State from `pg_not_found_log_answers()` (`pg_short_link_keys()`, every name of a key): a short link or a `*` pattern answers it (edit), one in the Recycle Bin holds the name (only while no page, file or pattern answers: the router passes a binned link over, `pg_not_found_log_answer_take()`), a live link whose page or file was deleted (gone, below), a page or file answers, the first part is a language directory (a note, no button), or Create redirect.
- Gone: `pg_not_found_log_answers()` joins the link's page and file names as `router.php` does and asks `pg_short_link_destination_gone()`. Such a link is dropped by the router, so the address answers 404 and the count keeps rising: the row says "A short link has this name, but its page or file was deleted: give it a new destination." with Edit, not the "Short link" badge.
- A gone link gives way to a page, file or pattern like a binned link, and wins over a binned link of the same name. Before #13379 it read as a handled short link. The dashboard's 404 card says "Broken short link".
- A `*` pattern whose page or file was deleted or sits in the Recycle Bin is gone too (`pg_not_found_log_pattern_take()`, `'pattern' => true`): `pg_short_link_location()` has no address, so `pg_short_link_not_found()` stops at that first match and the address answers 404. The row says "A wildcard short link matches this address, but its page or file was deleted: give it a new destination." with Edit; before the 404 log hunt it showed the "Wildcard" badge.
- Create redirect opens `add_short_link.php?name=…&redirect_code=301` (`pg_not_found_log_redirect_url()`): name and answer filled, the operator picks the destination, the usual checks on save.
- Export this view to Excel writes the address alone (no state note) and the whole referrer, which the cell cuts at 90 characters.
- Delete a row: POST with the token, everyone who opens the screen. Clear Log: administrators, others while mass deletion is on (`ui/log-screens-one-clear.md`).

Tests: `tests/not_found_log_test.php`, `tests/not_found_log_list_test.php`. PRs: #1420; the record side: `not-found-log.md`.
