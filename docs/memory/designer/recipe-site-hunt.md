---
name: recipe-site-hunt
description: Bug hunt of a recipe site with three thousand recipes and thirty thousand ingredient rows (#20685, 2026-12-25): import by name, search in rows and quotes, what the index stored; read clean, left
module: record_import, widgets_list_search, collection_rows
---

## What was walked?
- On a sandbox: a collection of 3,000 recipes whose ingredients are Record rows of a second collection (29,848), a designed list with filters from the address and a search, a detail page with comments and ratings, a form for readers' recipes, English beside Turkish.

## What was fixed?
- "Correct records from a file" with new lines added, records named by a field: the field that names them stayed empty, so 3,000 recipes came in without a title and a second run would add them again (`ui/record-import-engine.md`).
- A list's search with a Record rows field among its searchable fields read the rows' codes: an ingredient found nothing and "zzz" found a recipe by chance. It finds the rows' titles now (`form-list-search-rows.md`).
- A search in quotes looked for the quotes too and found nothing, in lists and in the shop: `pg_list_search_phrase()`.
- The site search stored "no ingredients" (the empty list's words) for every recipe. A record drawn for the index or an SEO check had no `?r=` for its lists; now it has.

## What read clean?
- Filter counts against SQL, empty and repeated values, a filter's address and canonical, page 7, a page past the end (404), Turkish letters and capitals.
- A planned recipe (404 and in no list before its minute), rows moved and removed, an earlier version loaded, a 13 MB photo and the server's limit named, a list pasted from Word, a title that is taken.
- One printed sheet, sitemap (2,950 records), feed, JSON-LD parsed, share tags.
- A held comment with stars and its approval; a form sent by a reader and the erasure of their form, answers and contact.
- English page, rows and list search.

## How fast?
- 3,000 records, 4 cores: the list 0.1 s, a search 0.25 s, one of three words 1 s.

## What was left?
- The rows' text in the site search came with #20706 (`site-search-record-rows.md`). Issues: a renamed choice in an address filter (#20707), comments without an account in an erasure (#20708).
- Not walked: the cookbook sold as a PDF, a real mail.
- Walked since: The page cache switched on: `core/site-walks-left-untried-hunt.md`.

Tests: `tests/form_list_search_rows_test.php`, `tests/record_import_test.php`.

Related: docs/memory/designer/collection-rows.md, docs/memory/designer/form-list-overview.md
