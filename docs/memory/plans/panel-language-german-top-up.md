---
name: panel-language-german-top-up
description: Plan (2026-12-22): the German panel pack lacks 8,125 of 88,077 keys added since it was offered; one top-up step (DE10) before 2026.11.0 ships
priority: 5
---

## Why?
- German was complete on 2026-11-27 (`core/lang-pack-german.md`). On 2026-12-22 `php tools/lang_pack.php de --count` shows 79,952 of 88,077: the keys later PRs added show English in a German panel.

## Which steps are there?
- DE10 (L) The top-up: `php tools/lang_pack.php de --missing`, in pieces of about 300 keys, written with `tr_add.php --lang=de --from=`, the terms of `core/lang-pack-german-terms.md`, no `{suffix:N}` kept. It ends when `--count` shows none missing and `--check` and `check_lang.php` are clean; the figures go into `core/lang-pack-german.md`. It writes every German shard: no other German wording PR runs beside it.

## Close-out
- With DE10: this file is deleted.
