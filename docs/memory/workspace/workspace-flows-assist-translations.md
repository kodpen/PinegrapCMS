---
name: workspace-flows-assist-translations
description: Translations area of the assistant box: kinds translation and record_translation, tool write_translation, language narrowing, the job's tool and texts, undo
---

## Where is it?
- `includes/workspace/assist_translation.php` (prefix `ws_assist_tr_`, plus `ws_assist_item_type()` and the writers `ws_change_write_translation()` / `ws_change_write_record_translation()`), loaded by `assist_areas.php`; tests `tests/workspace_flow_assist_translation_test.php`. Pictures `sources`, `scope`, `diff-translation`.

## Why two change kinds?
- A change row names one record (`record_type` + `record_id`), so a page's texts (`translation`, tag `page`) and a collection record's (`record_translation`, tag `form`, table `forms`) are two kinds sharing reader, check and writer; area `translations`, action `update` only.
- One field a target language (enabled, not the source), named by the code in lower case, value kind `texts` ([300, 20000] `WS_ASSIST_TR_TEXTS_MAX`/`_TEXT_MAX`, column `__tr:<code>`). No language: no kind (`ws_assist_tr_types()`).

## What does a change hold?
- A value is a map string id => text over all the record's texts in the language: `ws_change_record()` adds `__tr_sources` (id => text, format; `translation_uses` of owner `page`/`page_seo`, or `form_records` of the form with field `r<id>:…`), `__tr:<code>` ('' = no translation) and `__tr_reviewed:<code>`.
- `ws_changes_input()` lays the given texts over the record's (`ws_assist_tr_merge()` with the record's `__tr_sources`), each cleaned as the store writes it (`pg_tr_sanitize_incoming()`), so Undo's stale check passes (#14325); one the cleaning would empty stays for the check to refuse. An id the record does not use is refused. The stale check compares the whole map.
- `ws_assist_tr_check()` (in `ws_change_check()`): a reviewed translation is refused, each text passes `pg_tr_result_check()` as an API write does, and one that shows nothing (Unicode spaces only) where its source has words is refused (`ws_assist_tr_text_error()`); a refusal names the reason in words (`ws_assist_tr_refused_text()`, the CSV import's sentences).

## How is it written and undone?
- `ws_assist_tr_write()`: `pg_tr_save_translation()`, engine `assistant`, status `machine`; an empty text deletes the machine row; the page cache is marked dirty.
- Undo is the field undo (`ws_agent_undo_reverse()`): the old map goes back, a text that had none loses the one written.
- Each text goes back with the engine that wrote it: `workspace-flows-assist-translations-undo.md`.
- Who: a manager or above (as the Translations screen) who edits the page's folder, a record's form page's (`ws_assist_tr_allowed()`).

## What does the job get?
- `read_record` of a page or form adds `translations` {source_language, texts [{id, text}], missing {code: ids}} where the area is not off, with only the codes the narrowing keeps (`ws_assist_tr_codes_open()`).
- Tool `write_translation` (type page|form, id, language, texts, reason, rule), only where the catalogue has the kinds, never via `propose_change`: a propose_change of a translation kind is refused, naming write_translation (`ws_assist_tr_propose_refusal()`), since it would skip the empty-text guard; empty texts are left out, so it never removes a translation (#14325); it runs as a propose_change of the kind, texts of one language add up over calls, the gate gets the language as the field.

## How do narrowing and "Do not touch" work?
- Scope `translations` {languages}: `ws_assist_scope_reaches()` takes the change's fields, and every language must be chosen; outside: `read`. Narrow on the Permissions tab shows a chip a target language (offer `languages`).
- A page or record in "Do not touch" keeps its translations too (`ws_assist_never_has()` maps the kind by `ws_assist_item_type()`).
- `ws_assist_area_defaults()` gives translations `propose`, so a box saved before AB8 still reads as "Content editor".

Related: docs/memory/workspace/workspace-flows-assist-translations-list.md (the filter, the card, the drawer)
