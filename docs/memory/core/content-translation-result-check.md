---
name: content-translation-result-check
description: pg_tr_result_check(): when a translation of a site text is refused or marked suspicious, and why a brand name the glossary keeps is not suspicious
---

## When is an answer refused?
`pg_tr_result_check($source, $translated, $format, $keep_terms)` (`includes/translate/engines.php`) refuses an empty answer (`empty`), one whose `^^field^^` / `{var:N}` tokens or `[[ || ]]` marks around a field differ from the source (`placeholders`, `translation-plain-text-mails.md`) and, for an inline text, one without the same tags the same number of times (`markup`).
It also refuses as `empty` an answer that shows nothing where its source shows words (`pg_tr_text_blank()`: no character but `\p{Z}`/`\p{C}` once tags are left out and entities read). U+3000, U+00A0, `&nbsp;`, U+200B, U+FEFF, U+2060, direction marks, the Hangul fillers (U+115F, U+1160, U+3164, U+FFA0) and the braille blank U+2800 count as blank. A lone combining mark (U+0301 with no base) does not: it draws a mark.
Every writer calls it after `pg_tr_sanitize_incoming()`: `pg_tr_accept_result()` (Google, Pinegrap AI, Claude, browser engines), the save by hand (`pg_tr_hand_save()`, `picture-text-translation-hand.md`), the external API write (`translate_api_write_one()`), the CSV import (`pg_tr_csv_import()`) and the assistant's writer (`ws_assist_tr_text_error()`).

## When is it marked suspicious?
A length out of proportion (shorter than a fifth or longer than five times the source, sources over 3 characters), or an answer that is the source word for word while the source had something to translate. "Something to translate" is a run of `pg_tr_runs_split()` with the language's keep terms (`pg_tr_keep_terms($language)`, glossary rows marked "keep as it is").
Pinegrap AI and the browser's language model also mark an answer that looks like the neighbour's translation (`content-translation-neighbour-answer.md`). A suspicious translation shows in the Suspicious filter and is left out of the default "Approve all".

## What does the blank rule still let through?
Punctuation only, an emoji, words with a wide space between them, and a blank or invisible source kept blank. Before #16822 only the assistant's writer refused a blank answer (#16789); engine jobs and the API saved it as `machine` and the live page showed the text blank.
Each writer now shows: an engine job item fails with `empty`; the API lists the hash under `rejected` with reason `empty`; the CSV import lists "Line n: the translation shows nothing…"; the Translations screen's save answers "The translation shows nothing: it has only spaces or invisible characters…"; the assistant names the text and the same reason.

## Why are the keep terms passed?
Before #850 (PR #1023) the check split the source without the glossary: a text that is only a kept brand name ("Pinegrap" in a menu or a button) was never sent to an engine (no runs), came back as itself and was still marked suspicious by every engine, so each one had to be approved by hand. Every caller now passes `pg_tr_keep_terms($language)`; without them (the default) the old rule applies. Translations flagged before the fix keep their flag until written again.

## Where is it tested?
`tests/translate_result_check_test.php`.

## What does the CSV import report for a refused row?
`pg_tr_csv_import()` returns `problems` ("Line n: reason", the file line counting breaks inside quoted cells) for a bad hash and for each `placeholders` / `markup` / `empty` refusal (`pg_tr_csv_import_reason()`), and `error` for a file without the `hash` or `translation` column (it writes nothing). A blank line or a row of empty cells counts as skipped, not rejected. `translations_action.php` marks the missing-column error on the `csv` field and lists the first 20 problems as an error under the counts notice. Tested in `tests/translation_csv_import_test.php` (the DB-backed rows are not).
