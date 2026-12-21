---
name: panel-language-french
description: Plan (owner 2026-12-22): French as a panel language: a terms file (FR0), eight translating steps by shard (FR1-FR8) side by side, the step that offers it (FR9)
priority: 5
---

## What is asked?
- Owner (2026-12-22, `workflow/decisions-made-product-277.md`): French and Spanish are the next panel languages after German. The code `fr` is already one `config.software_language` can store (`core/software-languages.md`): no schema change.
- The method is German's, written in `core/lang-pack-translating.md`; read it before a step. Turkish holds 88,077 keys on 2026-12-22.

## What does every translating step keep?
- Formal address ("vous"), the French of France, the word `core/lang-pack-french-terms.md` gives for each term, a length near the English: a button has no room for a sentence. French puts a space before `:`, `?` and `!`; a key that ends in one keeps the mark and gets a no-break space before it.
- Only its own shards under `includes/local/fr/`, written with `php tools/tr_add.php --lang=fr --from=<file.json>`, in pieces of about 300 keys, each committed. No other file: the steps run side by side and never meet.
- The key's English is the source, the Turkish only tells a short key's meaning. Every `{var:N}`, `%s`, `{name}`, tag, entity, edge space and last punctuation mark stays; `{suffix:N}` is dropped, never kept (`core/lang-pack-german.md` says why).
- Done when `php tools/lang_pack.php fr --count` shows none missing for its shards and `--check` and `check_lang.php` are clean. The PR names the figures and twenty wordings read again where the panel shows them.
- The language is not offered until FR9: a half-made pack is seen by nobody.

## Which steps are there?
- FR0 (S) The terms file `core/lang-pack-french-terms.md`: the French word for each of the panel's most used terms, counted and written as `core/lang-pack-german-terms.md` was. Memory only; lands alone.
- FR1 (L) after FR0: shard t (14,698 keys).
- FR2 (L) after FR0: shard a (10,370 keys).
- FR3 (L) after FR0: shards s and r (10,856 keys).
- FR4 (L) after FR0: shards c and n (10,435 keys).
- FR5 (L) after FR0: shards p, w and o (12,012 keys).
- FR6 (L) after FR0: shards e, _, f and m (12,551 keys).
- FR7 (L) after FR0: shards b, d, i, l and h (10,755 keys).
- FR8 (L) after FR0: shards y, g, u, v, 0, k, q, j, z and x (6,400 keys).
- FR9 (M) after FR1 to FR8: French is offered, as written under "What does the last step do?".

## What does the last step do?
- The catalogue line `fr` ("Français", left to right, week from Monday) in `pg_software_language_catalog()` with its date pattern, and `tests/software_languages_test.php`.
- The top-up of the keys added since the translating steps.
- The panel opened in French at 1440 and 390 px: dashboard, Site Settings, an order, All My Pages, the designer, a Workspace channel. A broken button is fixed in the wording.
- It writes `core/lang-pack-french.md`; the PR body names the line `[NEW] Added French as a panel language.`

## Close-out
- With FR9: `core/software-languages.md` names the language, this file is deleted.
