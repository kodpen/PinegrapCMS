---
name: tree-list-records-found
description: Records only a tree list ("Records that point at the record") leads to: how sitemap.xml and the site search find them, what is left out, the quick index update, what it costs (#18970)
module: widgets_lists_tree, site_search
---

## Are the records only a tree list reaches in the sitemap and the site search?
- Yes, since #19722. Before, both read the list widgets alone: a help centre's sub-categories, drawn inside their category's row, had pages nobody could find (#18970). No extra public list of all categories or articles is needed any more.
- One reader for both: `pg_sw_tree_reach()` (`includes/fn/widgets_lists_tree_reach.php`, loaded on demand). `get_sitemap_info()` asks it after its lists; `pg_search_open_lists()` adds its records as entries with `ids`, which the index run, the quick update and the push notification's page picker read.

## Which tree lists count?
- In a list widget's row on a page the caller lists: for `sitemap.xml` a page in the site map, for the search a page included in site search. The page is public, not a draft, not in the recycle bin.
- In the record view of a public record page (also a part placed outside the view): for the records already found there. So a category page's articles are found through the category, and this repeats until nothing new is found.
- Both widgets open to everyone, no filter comparing the viewer.
- "Path to the record" adds nothing: a record above is found by the list that shows it.

## Which records are left out?
- What the page does not draw: past the list's limit (in its order), past 500 a field, below the fourth nested list, under a record that is not drawn, inside an element whose condition does not hold.
- A condition on a value the reader does not know (a statistic, a date compared as text, a field of the outer record inside a row) counts as not holding: the records are left out.
- A record outside its record page's filters, and one whose page is noindex (sitemap) or out of the search (search).
- A record a list widget of the caller already has: each is written once.

## When does the index follow a change?
- The hourly quick update takes in a new record, and every old one that came back with its category; the daily full pass drops one nothing leads to any more (a deleted or filtered one leaves the results at once, `help-centre-grows-hunt.md`).

## What does it cost?
- About 20 queries for a sitemap, by widgets and reference fields, never by record: 65 in all for 5,212 records on a sandbox, 0.1 s. A condition around a list adds one query for 500 records.

## What else changed with it?
- `sitemap.xml` reads every list widget of a page (`pg_sitemap_list_widgets()`); before, only the first of its type, so the second list's records were missing.

Tests: `tests/tree_list_records_found_test.php`.

Related: docs/memory/designer/record-tree-lists.md, docs/memory/designer/designer-records-site-search.md, docs/memory/visitors/sitemap-listed-pages.md
