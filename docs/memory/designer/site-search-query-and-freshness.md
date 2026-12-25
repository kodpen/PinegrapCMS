---
name: site-search-query-and-freshness
description: Site search: the query text in MATCH, the binned and archived page filter (advanced and simple), record and file labels, the index made due after a template install (#3550, #3551, #3552)
module: site_search
---

## Where is it?
`includes/fn/site_search.php`, used by the search widget (`_pg_sw_search_collect()` in `includes/fn/widgets.php`) and the legacy page (`get_search_results.php`). Only `SEARCH_TYPE = advanced` reads `search_items`.

## What does the query accept?
- `pg_search_boolean_terms($query)` turns any text into a valid fulltext string: a word keeps one leading `+`/`-` and one trailing `*`; `< > ( ) ~ @`, inner `*` and lone operators go; a word with a joining character (`multi-recipient`, `v2.1`, `Pinegrap'in`) and a quoted phrase become `"…"`; a single plain word is quoted. Nothing with a letter or digit left: `''`, no query runs (translated-page hits still list).
- Both ask `pg_search_index_match()`; Chinese, Japanese, Korean, Thai: [[unspaced-text]].
- Both paths first cut the text to 100 characters (`pg_search_query_text()`).
- `pg_search_needs_boolean_mode()`: `IN BOOLEAN MODE` only with quotes, `+`, `-` or `*`; plain words stay natural language mode. `pg_search_score_terms()` gives the words for the natural-mode score.
- The text is bound with `db_q()` placeholders through `pg_search_fulltext_items()`; a failed MATCH (false) logs one line and counts as no hits.
- Fixed (#3550): `*` or `+*` was a MySQL syntax error and ended the page with "Query failed.".

## Why is a binned page no longer found?
- Fixed (#3551): a page binned, archived or deleted after the daily run kept its rows; its link answered 404.
- `pg_search_items_live_sql(pg_recycle_bin_folder_ids())` in both queries: a row with a page needs the page to exist, still in the site search, in an existing, not archived, not binned folder; any row's `folder_id` must not be binned; a file's row (`page_id = 0`): [[site-search-document-text]]. Records carry their detail page's id, so they leave with it.
- Read live: the site search switch (the hourly delta reads only searchable pages; a page switched off stayed until the full pass) and the Drafts folder (a page taken off the site kept its public-folder row until the delta; it now counts only if indexed in Drafts).

## Does the simple search skip gone pages too?
Yes. The legacy page's simple search (`SEARCH_TYPE = simple`, `get_search_results.php`) filters its four queries (featured, regions, keywords, comments) with `$sql_live_pages`: folder not archived plus `pg_designer_not_binned_sql()`, as the widget's simple path does. Fixed (#6064): only the featured query checked the archive and none the bin, so a page answering 410 was listed.

## When does the index see a new design?
Its pages and articles within seconds: [[site-search-new-design]]. `pg_design_template_install()` also calls `pg_search_index_refresh_soon()` on success: it moves `cron_runs.last_run_at` of `update_search_index` back by the job's interval (`LEAST`, so never forward), and the dispatcher's next tick runs it. A run already holding the lock writes its own time at the end, so the request is lost then. Moving to the bin does not trigger it; the live filter covers it.

## How is a result labelled?
`pg_search_item_type()`: `file` (no page), `page` (url is the page's own encoded name), `record` (any other address the page shows: `?r=`, a pretty record address, `?id=` events). The widget reads each row with its page's name and title (`LEFT JOIN page AS sp`); a record's `__result_type_label` is its detail page's title (the template's "Topic", "Guide"), else `lang('Record')`; a file says `lang('File')`. `__result_type` is `record`/`file` for them. The legacy page shows no type.

## What was left of #3552?
Items 1 ("Guide" Kılavuz/Rehber), 2 (`sifre-…`, "Parola") and 4 (`lang` of untranslated text) need a decision.

## Tests?
`tests/site_search_query_test.php`: the term helper (operators, phrases, Turkish letters, empty), mode and score, the live SQL builder, item type, source checks of both call sites and the template install.
