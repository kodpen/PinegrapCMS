---
name: workspace-flows-assist-translations
description: Translations area of the assistant box: kinds translation and record_translation, tool write_translation, filter "Translation missing", language narrowing, the drawer's language tabs, undo
---

## Where is it?
- `includes/workspace/assist_translation.php` (prefix `ws_assist_tr_`, plus `ws_assist_item_type()` and the writers `ws_change_write_translation()` / `ws_change_write_record_translation()`), loaded after `assist_diff.php`; tests `tests/workspace_flow_assist_translation_test.php`. Pictures `sources`, `scope`, `diff-translation`.

## Why two change kinds?
- A change row names one record (`record_type` + `record_id`), so a page's texts (`translation`, tag `page`) and a collection record's (`record_translation`, tag `form`, table `forms`) are two kinds sharing reader, check and writer; area `translations`, action `update` only.
- One field a target language (enabled, not the source), named by the code in lower case, value kind `texts` ([300, 20000] `WS_ASSIST_TR_TEXTS_MAX`/`_TEXT_MAX`, column `__tr:<code>`). No language: no kind (`ws_assist_tr_types()`).

## What does a change hold?
- A value is a map string id => text over all the record's texts in the language: `ws_change_record()` adds `__tr_sources` (id => text, format; `translation_uses` of owner `page`/`page_seo`, or `form_records` of the form with field `r<id>:…`), `__tr:<code>` ('' = no translation) and `__tr_reviewed:<code>`.
- `ws_changes_input()` lays the given texts over the record's (`ws_assist_tr_merge()`); an id the record does not use is refused. The stale check compares the whole map.
- `ws_assist_tr_check()` (in `ws_change_check()`): a reviewed translation is refused, each text passes `pg_tr_result_check()` as an API write does.

## How is it written and undone?
- `ws_assist_tr_write()`: `pg_tr_save_translation()`, engine `assistant`, status `machine`; an empty text deletes the machine row; the page cache is marked dirty.
- Undo is the field undo (`ws_agent_undo_reverse()`): the old map goes back, a text that had none loses the one written.
- Who: a manager or above (as the Translations screen) who edits the page's folder, a record's form page's (`ws_assist_tr_allowed()`).

## What does the job get?
- `read_record` of a page or form adds `translations` {source_language, texts [{id, text}], missing {code: ids}} where the area is not off, with only the codes the narrowing keeps (`ws_assist_tr_codes_open()`).
- Tool `write_translation` (type page|form, id, language, texts, reason, rule), only where the catalogue has the kinds, never via `propose_change`; it runs as a propose_change of the kind, texts of one language add up over calls, the gate gets the language as the field.

## How do narrowing and "Do not touch" work?
- Scope `translations` {languages}: `ws_assist_scope_reaches()` takes the change's fields, and every language must be chosen; outside: `read`. Narrow on the Permissions tab shows a chip a target language (offer `languages`).
- A page or record in "Do not touch" keeps its translations too (`ws_assist_never_has()` maps the kind by `ws_assist_item_type()`).
- `ws_assist_area_defaults()` gives translations `propose`, so a box saved before AB8 still reads as "Content editor".

## Which filter?
- `translation_missing` {kind, days 0, languages}: a source with `translation` (`page`, or `record` for form sources) on a site with target languages; SQL `ws_assist_tr_missing_sql()`, no language chosen = every target language. Chip "Translation missing · EN, DE"; on the Job tab the filter's language chips sit under the filters.

## What do the card and the drawer show?
- Items and card rows stand under the page or record (`ws_assist_item_type()`). Row title "<title> · EN, DE"; applied, line "Translation written".
- Drawer: a tab a language "Translation EN · 14 new" (or "N changed"), columns "Source · <language>" and "The assistant's translation · <language>", first `WS_ASSIST_TR_FOLD` (3) texts, then "… N more texts" / "… N more". No Edit on these tabs.
