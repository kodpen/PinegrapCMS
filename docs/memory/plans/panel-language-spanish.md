---
name: panel-language-spanish
description: Plan (owner 2026-12-22): Spanish as a panel language: a terms file (ES0), eight translating steps by shard (ES1-ES8) side by side, the step that offers it (ES9)
priority: 5
---

## What is asked?
- Owner (2026-12-22, `workflow/decisions-made-product-277.md`): French and Spanish are the next panel languages after German. The code `es` is already one `config.software_language` can store (`core/software-languages.md`): no schema change.
- The method is German's, written in `core/lang-pack-translating.md`; read it before a step. Turkish holds 88,077 keys on 2026-12-22.

## What does every translating step keep?
- Formal address ("usted"), neutral international Spanish with no regional word where a common one exists, the word `core/lang-pack-spanish-terms.md` gives for each term, a length near the English: a button has no room for a sentence. A question or exclamation opens with `¿` or `¡`.
- Only its own shards under `includes/local/es/`, written with `php tools/tr_add.php --lang=es --from=<file.json>`, in pieces of about 300 keys, each committed. No other file: the steps run side by side and never meet.
- The key's English is the source, the Turkish only tells a short key's meaning. Every `{var:N}`, `%s`, `{name}`, tag, entity, edge space and last punctuation mark stays; `{suffix:N}` is dropped, never kept (`core/lang-pack-german.md` says why).
- Done when `php tools/lang_pack.php es --count` shows none missing for its shards and `--check` and `check_lang.php` are clean. The PR names the figures and twenty wordings read again where the panel shows them.
- The language is not offered until ES9: a half-made pack is seen by nobody.

## Which steps are there?
- ES0 (S) The terms file `core/lang-pack-spanish-terms.md`: the Spanish word for each of the panel's most used terms, counted and written as `core/lang-pack-german-terms.md` was. Memory only; lands alone.
- ES1 (L) after ES0: shard t (14,698 keys).
- ES2 (L) after ES0: shard a (10,370 keys).
- ES3 (L) after ES0: shards s and r (10,856 keys).
- ES4 (L) after ES0: shards c and n (10,435 keys).
- ES5 (L) after ES0: shards p, w and o (12,012 keys).
- ES6 (L) after ES0: shards e, _, f and m (12,551 keys).
- ES7 (L) after ES0: shards b, d, i, l and h (10,755 keys).
- ES8 (L) after ES0: shards y, g, u, v, 0, k, q, j, z and x (6,400 keys).
- ES9 (M) after ES1 to ES8: Spanish is offered, as written under "What does the last step do?".

## What does the last step do?
- The catalogue line `es` ("Español", left to right, week from Monday) in `pg_software_language_catalog()` with its date pattern, and `tests/software_languages_test.php`.
- The top-up of the keys added since the translating steps.
- The panel opened in Spanish at 1440 and 390 px: dashboard, Site Settings, an order, All My Pages, the designer, a Workspace channel. A broken button is fixed in the wording.
- It writes `core/lang-pack-spanish.md`; the PR body names the line `[NEW] Added Spanish as a panel language.`

## Close-out
- With ES9: `core/software-languages.md` names the language, this file is deleted.
