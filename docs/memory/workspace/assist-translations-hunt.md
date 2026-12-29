---
name: assist-translations-hunt
description: Bug hunt of the translations an assistant's job writes (2026-12-19): a translation that shows nothing is refused; Undo puts an engine's text back with its engine; the 300-text cap left
---

## What was read?
- `includes/workspace/assist_translation.php` whole: kinds and fields, `ws_assist_tr_value()` / `_merge()` / `_check()` / `_allowed()` / `_write()`, `read_record`'s texts, the tool's arguments, the filter "Translation missing", the drawer's tabs and pane, the card's title.
- Callers for how values arrive: `ws_changes_input()`, `ws_change_apply_record_check()` (the stale check), `ws_agent_undo_reverse()` / `ws_agent_change_undo()`, the tool in `assist_jobs.php`, the gate and "Do not touch" in `assist_areas.php`, the trial's adding up.

## What was fixed?
- A translation of nothing but an ideographic, no-break or zero-width space passed `pg_tr_result_check()` (it trimmed ASCII spaces only) and hid the text on the live page in that language. Since #16822 `pg_tr_result_check()` itself refuses a text that shows nothing where its source shows words (`pg_tr_text_blank()`, `core/content-translation-result-check.md`), for every writer; `ws_assist_tr_text_error()` only calls it. The Hangul fillers and the braille blank count as blank too.
- Rare case still open: a translation of only combining marks with no base (U+0301) still passes; it draws a mark (often on a dotted circle), so it was not counted as blank. Test: `tests/workspace_assist_translation_hunt_test.php`.

- Undo of a text an engine wrote (Google) put it back with engine `assistant`, so the page lost the `-x-mtfrom-` mark the Cloud terms ask for. Architect (2026-12-19, agent channel note 39): the change record also keeps the engine of each text it replaced (in the existing `fields` JSON, no schema change) and Undo puts that engine back; an old record without it behaves as before. Done in #16916 (`workspace-flows-assist-translations.md`).

## What was read clean?
- Merge: ids the record does not use are refused; texts are cleaned as the store writes them, so Undo's stale check passes; length is counted in characters (`mb_strlen`).
- Stale check on Undo and Apply: a person's edit on the Translations screen is saved `reviewed` with its text, so the compare of the text refuses, and a reviewed text is refused by the check; a changed source text gets a new string id, so the map differs.
- Gate: every language of a change must be one the box keeps; scope codes are lowercased on save and all 60 known codes fit its pattern. "Do not touch" maps the kind to its page or record.
- Who: role 2 or above; `pg_folder_edit_access()` lets roles 0–2 edit every folder, so the folder test adds nothing for them. A record gone meanwhile reads "The record is gone."
- Write: an empty text deletes only a `machine` row; `pg_tr_save_translation()` keeps a reviewed row; pages and the page cache are marked.
- Pane and card title: escaped with `h()`.

## What was left?
- `ws_assist_tr_record()` reads at most 300 texts by position, while `ws_assist_tr_missing_sql()` looks at all: a page whose missing texts lie past the 300th is picked by the filter each run and the job finds nothing to write.
- The tool's "language is one of" error names every target language, not only those the box keeps; the gate refuses the others.
