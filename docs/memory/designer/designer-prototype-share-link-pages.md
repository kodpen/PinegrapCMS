---
name: designer-prototype-share-link-pages
description: Pages opened on a prototype share link (prototype_links.pages_opened, PF9 #12746): when a page counts, the one UPDATE, the 200 limit, the dialog's count and "Show pages"
module: prototype_links
---

## What does the Share prototype dialog show?
- A link's line ends, after "Last opened: …", with "12 of 37 pages opened": pages opened through that link of the design's pages now. A link nothing was opened through shows nothing more.
- Beside it the quiet link "Show pages" ("Hide pages" while open) lists the design's pages in the map's order: a tick, the label and "First opened: …", or a dash and the label.
- A revoked or expired link keeps both. A phone preview's link and a release bundle's link record nothing and show neither.

## Where is it stored?
- `prototype_links.pages_opened` TEXT NULL (step `upgrade_2026_11_0_prototype_link_pages()`, 11.0.296, behind `install_table_exists()`): pairs `<page id>:<unix time>,` in the order of first opening, at most 200 (`pg_proto_link_pages_limit()`). NULL: nothing opened. No index, no backfill.
- Read only behind `pg_proto_link_pages_ready()` (`pg_schema_has('prototype_links', 'pages_opened')`): without the column nothing is written and a row shows no count.
- No personal data: no person, session or address is kept, so `includes/fn/privacy_inventory.php` is unchanged.

## When does a page count?
- `pg_proto_link_page_counts()` in `prototype.php` after the page is settled and before the phone shell: a GET by a human (`waf_classify_bot()`), the page itself drawn (no fallback, not the sign-in note of `pg_proto_link_page_shown()`, the frame signed: no key draws nothing), a design's link that is neither a phone preview's nor a bundle's.
- A move inside counts (`page` named is how a second page is opened), unlike a use (`pg_proto_link_counts_use()`). Never: HEAD, a bot, the password form, the 404, a frame request, the designer's own Play. The designer opening the address counts like anyone.

## How is it written?
- `pg_proto_link_record_page()`: one conditional UPDATE, `pg_proto_link_page_open_sql()`, appends the pair only while the text holds no pair of that page (`LOCATE(',<id>:', CONCAT(',', pages_opened)) = 0`) and fewer than 200 commas. Two browsers at once keep one pair; a page opened again writes nothing.
- The session note `$_SESSION['software']['prototype_link_pages'][link][page]` spares the UPDATE for a page this browser counted; with cookies refused the UPDATE's own condition holds.

## How is it read?
- `pg_proto_link_pages_opened()`: page id to time, a pair that is not two whole numbers and a page's second pair dropped.
- `pg_proto_links_panel_rows()` gives each row `pages_opened`: per page of the design the id, the label and `opened_at` (0: not yet); a page deleted since is in neither figure; empty for a phone or bundle link and for a row read before the column. `pg_proto_link_summary()` and the API's rows do not carry it.

## What does the dialog show for a design without a draft?
- "This design has no draft pages." and what to do stand in place of the New link form (`[data-ps-none]`, `showForm()`): the server refuses such a link, and said so only after the form was filled in.

Related: docs/memory/designer/designer-prototype-share-links.md, docs/memory/release/migration-step-helpers.md
