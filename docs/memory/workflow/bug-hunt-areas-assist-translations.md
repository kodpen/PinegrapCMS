---
name: bug-hunt-areas-assist-translations
description: The second bug hunt of the assistant box's Translations area (2026-12-08, after #14325): propose_change of a translation kind refused, the check's refusal in words, what was read clean and left
---

## Which area was hunted?
- Translations an assistant job writes: `includes/workspace/assist_translation.php` and its test, the tools in `assist_jobs.php` (write_translation, propose_change, read_record), the stale check and Undo in `changes.php` / `agent_tiers.php`; `includes/translate/` read. The first hunt of the area: `bug-hunt-areas-assist-translation.md`.

## What was fixed?
- propose_change called by the model with type `translation` or `record_translation` (the tool's enum leaves them out, but the call was not refused) skipped write_translation's guard: `{"12": ""}` passed and, once approved or applied, deleted the text's machine translation. `ws_assist_tr_propose_refusal()` refuses it and names write_translation; write_translation's own call passes (`$state['tr_writing']`).
- A text the store's check refused was told as "The translation of "…" was refused: placeholders" (the raw code of `pg_tr_result_check()`), to the person approving too. `ws_assist_tr_refused_text()` gives the reason in words with `pg_tr_csv_import_reason()`, as the CSV import does.

## What was read clean?
- Kinds and fields by code (pt-BR), the record's sources (`form_records` field `r<id>:…` matches only its own record), the narrowing in read, filter and gate, the reviewed check at proposal and apply, the writer and the store's reviewed keep, the field undo with a text reviewed since (refused, kept), texts adding up over calls, the drawer, the card title, who may write (a manager, as the Translations screen, which checks no other page's folder for a manager either).

## What was left, and why?
- A person's draft typed on the Translations screen with "machine" status (engine `manual`) can be replaced by a job's text: the store and the translation API protect only reviewed texts, so this is the store's rule, not this area's fault; changing it is a product question.
- Undo puts an earlier machine text back under engine `assistant`, so the earlier engine's name is lost; the text is right.
- The first hunt's leftovers (whole-map stale check, reviewed texts not marked in read_record, 300 texts) stand.

## What was not run?
- No database or sandbox: the fixes are tried by the unit tests of the pure functions (`tests/workspace_flow_assist_translation_test.php`). No screen changed.
