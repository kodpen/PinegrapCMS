---
name: translations-api-record-texts
description: A form record's texts in the translation store are read by whoever may read the record: forms:read and the form's own rules; counts, writes, updates and Claude's jobs without it
module: translate
---

## Who reads a record's text in the translation store?
- Whoever may read that record. A text used by form records (`translation_uses.owner_type = 'form_records'`, `owner_id` the form page) asks for `forms:read` and the per-form rule of the submissions endpoint beside `translations:read`.
- One condition on the uses: `pg_tr_reach_where()` in `includes/translate/reach.php`; the per-form part is `api_form_owner_filter()` of `includes/api/resources/forms.php`, never a copy. A new reader of the store asks it.

## And a text of a file that came with a submission?
- Whoever may read the file: docs/memory/core/submission-file-translation-texts.md. Its answers have the shape below.

## And a text whose owner cannot be told?
- It is given to nobody over the API, MCP and Claude's queue, a reader of every record included: a text without a use, and one whose use names a page, a record or a file that is gone (`pg_tr_reach_known()`). `pg_tr_reach_where()` always holds this condition, so it is never `''`.
- A reader of every record (`pg_tr_reach_every()`) still sees every update with the update's own counts; its failed texts leave such a text out, and Claude's queue closes it as skipped.
- Architect (2026-12-30): the rule is for owners a visitor can write, and for pages. A deleted product's or shared component's texts are the team's own, whose reader had the right to them already; they leave the list with the next extraction, so no other owner type is asked whether it still stands.

## What does a caller without that right see?
- The text is not there: not in `GET /translations/strings`, its counts, the languages' counts, a refresh's `pending` and `segments`, nor an update's counts and failed texts.
- A hash of it is `stale` in `POST /translations` and `/translations/status`, as one the site never had; `all: true` leaves it out.
- An update of that form's records alone is not listed and is 404. An update the caller starts leaves such texts out.
- A text a page draws as well stays readable for that use; the answer names the page use only, with that use's neighbours.

## And Claude's jobs?
- Items the application may not read are closed as skipped, so the job still ends; its counts leave them out. The key made on Claude's card holds `forms:read`, so nothing changes for it.

## And Pinegrap AI and a guest in the conversation?
- Pinegrap AI is asked with the person's own rights through the handlers' `_for` functions (`ws_report_ai_runner()`).
- With a guest among the readers, the translation texts lose their contact values as submissions do: docs/memory/workspace/assistant-contact-values.md.

## Why is the Translations screen not narrowed?
- The list, import and export ask for the manager role, which reads every form. A page editor (role 3) reaches the texts of a page they edit; a text only records use is not told to them.

## Where is it tested?
- `tests/translate_record_texts_reach_test.php`.

Related: docs/memory/api/translations-api-updates.md, docs/memory/api/translations-api-dry-run.md
