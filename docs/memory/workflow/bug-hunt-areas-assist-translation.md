---
name: bug-hunt-areas-assist-translation
description: The bug hunt of the assistant box's Translations area (assist_translation.php, 2026-12-08): what was checked, fixed and left
---

## Which area was hunted?
- Translations an assistant job writes: `includes/workspace/assist_translation.php` (proposals, approval, which language and field), its callers in `changes.php`, `assist_jobs.php`, `assist_list.php`, `assist_diff.php`; `assist_card.php` read only.

## What did #14325 fix?
- Undo of an applied translation was refused ("The record changed after this change, so it cannot be undone.") whenever the store cleaned the assistant's text on write (double spaces, line ends, `&amp;`, inline markup): the change kept the raw text, the record the cleaned one. `ws_assist_tr_merge()` now cleans each text with the record's source format, so the change keeps what the store writes (`workspace/workspace-flows-assist-translations.md`; the filter in `-list.md`).
- An empty text given to `write_translation` (models send "" for a text they leave) removed an existing machine translation on approval: `ws_assist_tr_tool_args()` leaves empty texts out, and only empty ones are refused.
- "Translation missing" with no language chosen looked at every target language, so a box narrowed to one language picked records lacking only another, did nothing on them and used its run's records on them again each run: the filter takes the narrowing (`ws_assist_tr_filter_codes()`), in the run and in the trial.

## What was read clean?
- The kinds and fields by language code (pt-BR kept as `__tr:pt-BR`, field `pt-br`), the record's texts and reviewed ids, the reviewed and engine checks at proposal and at apply, the writer (machine rows only removed, reviewed kept), the field undo, who may write (`ws_assist_tr_allowed()`), read_record's texts with the narrowed codes, the gate's languages, texts adding up over calls, the drawer's language tabs and pane escaping, the card's title and "Translation written" line.

## What was left, and why?
- The stale check compares the whole map, so a page edit or another engine filling an untouched text of the page between proposal and approval makes the proposal stale; documented as the design in the area's memory.
- read_record does not mark reviewed texts: a call that names one is refused with the text named and the job writes again; no data is lost.
- A page with more than 300 texts offers its first 300 only, while the filter counts all of them, so such a page can be picked again; rare, left.

## What was not run?
- No database: the fixes are tried by unit tests of the pure functions (`tests/workspace_flow_assist_translation_test.php`); the store's cleaning is called for real in them.
