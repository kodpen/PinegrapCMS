---
name: translate-engines-hunt
description: The bug hunt of the content translation engines (2026-12-10): Google Cloud Translation, Pinegrap AI, the shared run and check helpers; what it fixed and what it read clean
module: translate
---

## What did the hunt read?
- `includes/translate/engines.php`, `engine_google.php`, `engine_ai.php`, `context.php` (the AI package, instructions and answer reading), the server job loop and fallback in `jobs.php`, `pg_tr_sanitize_incoming()` in `store.php`, and Google's try on Connections.

## What did it fix?
- Portuguese (Portugal), our `pt`, was sent to Google as `pt`, which Google translates as Brazilian Portuguese. `pg_tr_google_code($code, $role)` now asks for `pt-PT` as the target, `pt` for Brazil's `pt-BR`; as a source both are `pt`.
- `pg_tr_google_protect()` put its `notranslate` span inside a tag when a token or a kept glossary term stood in an attribute (`href="https://pinegrap.com/"` with the term Pinegrap): the span's quotes ended the attribute and broke the link. Tags are now matched first and left as they are.
- Pinegrap AI asked for at most 2,000 answer tokens per batch, so one long text (a product description, alone in its batch) was cut off on every run and never translated. `pg_tr_ai_max_tokens()` follows the batch's characters, a token a character plus 50 an item, between 2,000 and 8,000 (some providers refuse more than 8,192).
- `pg_tr_ai_parse_answer()` read a list answer (the request's own shape, which small models often give back) as an empty object: no second try, every text of the batch failed. A list of items is read by `id` (`translation` or `text`), and an answer with nothing readable is `null`, so the batch is asked again. An answer that is really the neighbour's: `content-translation-neighbour-answer.md`.
- Tests: `tests/translate_engines_test.php`.

## What was read and found clean?
- Google's batches (100 texts, 25,000 characters) keep each answer under its id; a batch that fails does not stop the others counting; what becomes of its texts: `content-translation-google-lasting-error.md`, `content-translation-passing-error.md`.
- Google's error text carries Google's message or the HTTP status, never the key (the key goes in the address, which no error repeats).
- `pg_tr_runs_split()` / `pg_tr_runs_join()` keep tags, tokens and edge spaces; a missing or empty run refuses the join.
- `pg_tr_result_check()` refuses an empty answer, lost tokens and changed tags before anything is written.
- The fallback engine: only the call that closes an update hands on, and an update on the fallback engine has none.

## What was left as an issue?
- A server engine that answered nothing with a lasting error kept the update waiting a day before the fallback engine took over: issue #14818, fixed for Google (`content-translation-google-lasting-error.md`, PR #14938).

Related: docs/memory/core/content-translation-fallback-engine.md, docs/memory/workflow/bug-hunt.md
