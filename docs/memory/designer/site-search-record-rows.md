---
name: site-search-record-rows
description: Site search finds a record by the Record rows its page shows (#20706): what the entry holds, what is left out, when a changed or deleted row renews it, other languages, cost
module: site_search_rows, collection_rows
---

## Does the site search find a record by what stands in one of its rows?
- Yes. Owner (2026-12-25): "Yes, the rows seen on the page". The record is found, never the row. A recipe that names saffron only among its ingredients was not in the results before (#20706).
- The index draws the record's page as a signed-out visitor, its list "Rows of the shown record" with it, so the list itself says which rows and fields count: its filters, its limit ("Maximum results"), conditions in the row, unfinished rows, a list of the viewer's own rows. Nothing copies those rules.

## What differs from the page a visitor sees?
- All the pages of the list are drawn at once (`$index_rows` in `_render_system_widget_form_list()`), as a visitor can turn to each of them.
- A field for office use only is not printed, also where the row's design names it; a condition on it still reads it, so what it hides stays hidden (`pg_search_rows_open_template()`).
- Without a row nothing of the list is drawn: its words for an empty list would be found on every such record.
- The result's text is the record's description as before; a row's words are found, not quoted.

## When is an entry renewed?
- At the next hourly run after the record or one of its rows changed: `pg_search_rows_changed()` gives each record its rows' newest time, once a record however many rows an import wrote. Adding, removing and moving a row changes the record itself.
- A row deleted on its own screen, from the list or over the API leaves its code in the record's field and no time behind: `pg_submitted_form_delete()` notes the record in the `config_text` row `search_rows_due`, and the next hourly run reads and empties it.
- A changed page layout, a row that a date filter lets in or out: at the daily full pass, as for the record's own text.
- The index is written again with the update by step 11.0.388 (`pg_search_index_rebuild_soon()`), which reads the rows with this code. A site already past that step gets the rows at its next daily pass or with "Update Search Index".

## And on a page in another language?
- `pg_search_rows_translated()` (called by `pg_tr_search_records()`): the records whose rows' translations hold every word, when the page's list has "translate records" on and the text the translation was made from stands in the entry as whole words. So a hidden row is not found by its translation either. The first hundred records.

## What does it not read?
- The older way round, a second collection pointing back by a reference ("shown record" filter): its list is drawn into the entry, but its changed records do not renew it before the daily pass.

## What does it cost?
- On 3,000 recipes with 30,084 rows: 200 recipes take 14.7 s, 14.4 s without their rows. Looking for what changed takes 0.04 to 0.1 s an hour, also when every row changed. A save does nothing for the index; a deleted row adds about 1 ms.
- A field holds 100 rows at most and the list draws 500; `search_items.content` is a longtext.
- `search_rows_due` holds some 5,900 rows' codes; past them the next run reads the whole index again.

Tests: `tests/site_search_rows_test.php`.

Related: docs/memory/designer/collection-rows-list.md, docs/memory/designer/designer-records-site-search.md, docs/memory/designer/search-index-resumable-pass.md
