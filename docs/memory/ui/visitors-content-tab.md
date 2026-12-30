---
name: visitors-content-tab
description: The Content tab of Visitors (PR #23632): rising and falling cards of the chosen period, the rule line, the records table with its kind, collection, search and export in its own head
---

## What does the tab show?
- `includes/visitors/content.php`. Four cards (rising and falling articles, rising and falling products; three rows each), one line that states the rule, then one table of records.
- The table's head holds the kind (Pages, Articles, Products, Landing pages, with their counts), the collection (articles) or group (products), search and export. That menu is there only when there is more than one to choose.
- It opens on Articles when one was viewed in the period, else on Pages.
- Columns: the record with its collection or group and address, trend, Views, Change, Clicks, Scrolled to the end; 25 rows of 44 px a page. A dash where nothing was measured. Landing pages keep visits, forms, orders and the change.
- No products cards without commerce; no articles cards on a site with neither a blog form nor a collection.
- A record's name, in the cards and the table, opens its own view (`visitors-record-view.md`); a page's and a landing page's name opens the page.

## Which rule says rising or falling?
- The dashboard card's (`dashboard-v2-moves-card.md`), over the chosen period: `pg_content_moves_candidates()`, `pg_content_moves_articles()` / `_products()`, `pg_content_moves_pick()`. No second copy.

## Which record stands under which kind?
- `pg_visitors_content_split()`: an article is a record `pg_content_named()` names; another form's record stands under Pages, for staff roles only.
- A product group stands under Products, its second line "Product group": beside its page's row it would read as part of that page's views. No card takes a group. A chosen group shows its products and its own row (`pg_visitors_content_members()`).
- The page that draws the records leaves the pages (`workflow/decisions-made-product-158.md`). A record deleted or not told to the reader has no row and is in no count.
- Who is told what is judged on all rows before they are cut, so a page of the table stays full; the export asks the same function. The export's Kind column (Product, Product group) keeps anybody from adding both up as products.

## What is in the address?
- `content_kind`, `content_collection`, `content_search`, `content_sort` (`views`, `change`, with `_up`), `content_page`, `content_export=1`; the link ends in `#content_records`, so a choice comes back to the table. The names are kept by the period field (`frame.php`) and by the late part (`later.php`).
- `#content_section` and `visitors.php?tab=content` open the tab as before.

## How is it read?
- `pg_visitors_content_read()`: both periods in one grouped read on `idx_date_content`, at most 5,000 rows, and one read of the pages without an id. Trend, clicks and scroll are read for the 25 rows shown.
- The query count does not follow the number of records. The export reads its rows in one go.

## What does it cost?
- Sandbox, 2026-12-29, PHP 8.6: 3,000 articles, 1,000 products, 306,591 rollup rows. The late part for 90 days: 47 queries and 0.26 to 0.6 s, 46 KB; with Products chosen 51 and 0.25 s, 53 KB (before: 51, 0.53 s, 28 KB). The whole page for 30 days: 65 queries, 0.13 to 0.25 s, 209 KB (before: 68, 0.23 s, 191 KB); 73 queries for role 3; 48 with no record at all.
- CSV of 2,975 articles: 2.7 to 3.9 s, 313 KB.

## Which traps are behind it?
- `pg_form_content_context()` sits in `fn/form_reply.php`, which `pg_content_named()` loads only when a record was viewed: a period without one answered 500 until the tab loaded the module itself.
- Visually hidden text inside a scrolling table widens a phone's page unless the scrolling box is `position: relative`.
- `lang('Change')` is the verb in Turkish: the heading is "Change vs. earlier".

Tests: `tests/visitors_content_test.php`, `tests/content_named_test.php`, `tests/visitor_content_reads_test.php`.

Related: docs/memory/visitors/visitors-content.md, docs/memory/ui/visitors-tabs.md
