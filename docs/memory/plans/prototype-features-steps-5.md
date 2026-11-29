---
name: prototype-features-steps-5
description: Plan prototype-features, PF9: the pages opened on a share link: the column prototype_links.pages_opened, when a page counts, the one UPDATE that writes it, the dialog's count and list, the tests
---

## Where is the plan?
- `prototype-features.md`. Decided: `workflow/decisions-made-schema-57.md` (poll 271). `SD` is `assets/js/style_designer.src.js`, `PL` `includes/fn/prototype_links.php`.

## PF9: how is the screen put together? (board F8)
- In the "Share prototype" dialog a link's line ends, after "Last opened: …", with "12 of 37 pages opened": the pages opened through that link, of the pages the design has now. A link nothing was opened through says no more than today.
- Beside it the quiet link "Show pages" ("Hide pages" while open). Under the row it lists the design's pages in the map's order: a tick, the name and when it was first opened (drawn as the row's other times), or a dash and the name alone.
- A revoked or expired link keeps both. A phone preview's link and a release bundle's link record nothing and show neither.
- It counts whoever opens the address, the designer too; no person, session or address is kept.

## PF9: what is stored?
- One column by a step of the open version (`includes/migrations/2026.11.0.php`, behind `install_table_exists()` as the table's later steps): `prototype_links.pages_opened` TEXT NULL. NULL: nothing opened. No index, no backfill.
- Its text is pairs `<page id>:<unix time>,` in the order of first opening, at most 200.
- Read behind `pg_schema_has('prototype_links', 'pages_opened')`: without the column nothing is written and a row shows no count.

## PF9: when does a page count, and how is it written?
- In `prototype.php` where the shell's page is settled (after `pg_proto_link_start()`, line 754): a GET by a human (`waf_classify_bot()`), the page itself drawn (`fallback` false, not the note of `pg_proto_link_page_shown()`), the link neither a phone preview's nor a bundle's. A move inside counts: `page` named is how a second page is opened.
- Never: HEAD, a bot, the password form, the 404, a frame request (`frame=1`: its shell has counted), the designer's own Play.
- New pure `pg_proto_link_page_counts()` beside `pg_proto_link_counts_use()` (PL 648).
- Written by one conditional UPDATE, as a password's tries are (`pg_proto_link_attempt_sql()`): new pure `pg_proto_link_page_open_sql($link_id, $page_id, $now)` appends the pair only while the text holds no pair of that page and fewer than 200. Two browsers at once lose nothing; a page opened again writes nothing.
- A session note (as `prototype_link_seen`) spares the UPDATE for a page this browser has counted.

## PF9: how is it read?
- New pure `pg_proto_link_pages_opened($text)`: page id to time; a pair that is not two whole numbers and a page's second pair are dropped.
- `pg_proto_links_panel_rows()` (PL 1894) gives a row its pages: for each page it was handed the id, the label and the time or 0. A page deleted since is in neither figure. `pg_proto_link_summary()` and the API's rows stay as they are.
- The count and the list in SD (`_pgPrototypeShareDialog()`).

## PF9: where does it break, and which test?
- A design of more than 200 pages (the count stops at 200); a page deleted or added after the link was made; a password link (counted only past the form); cookies refused (the UPDATE's own condition keeps one pair a page); `prototype_links` in `includes/fn/privacy_inventory.php` (the column holds no personal data: the PR says so).
- Red first in `tests/prototype_links_test.php`: the SQL (the pair, both conditions, whole numbers only), the reader (order, a bad pair, a double), `pg_proto_link_page_counts()` (HEAD, a bot, a fallback, a phone link, a bundle's), the panel rows (a deleted page, nothing opened).
- The step is rerun twice on a dev database. The PR names the `[SCHEME]` item `prototype_links.pages_opened`.

Related: docs/memory/plans/prototype-features.md, docs/memory/designer/designer-prototype-share-links.md, docs/memory/release/migration-step-helpers.md
