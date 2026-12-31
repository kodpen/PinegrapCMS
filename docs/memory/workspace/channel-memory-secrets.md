---
name: channel-memory-secrets
description: What no Workspace memory keeps (passwords, keys, card numbers; where others read, e-mails and phones): the doors, where each line is drawn, the code memory_not_kept, the System Status tile
module: memory_secret_status
---

## What is refused, and where is it asked?
- `ws_memory_secret_kind($text, $contacts)` (`includes/workspace/memory_secrets.php`, pure) answers `private_key`, `key`, `password`, `card`, `email`, `phone`, `unread` or ''. The kind, never the value: no message, log line or test output repeats it. `$contacts` is false for a person's own memory, which keeps e-mail addresses and phones.
- `ws_memory_check()` asks it through `ws_memory_secret_fault()` for title, text, project and each tag; a title ending in the word for a password is read together with the text. So the panel, `/memory`, the API and MCP, the change kind `memory` and a flow box's notes all have it.
- The move to the general memory never went through `ws_memory_check()`: `ws_memory_move_check()` asks for the record it moves. `tests/workspace_memory_secrets_test.php` counts the doors; a new one asks first.
- The file is loaded by its callers, not by `bootstrap.php`.

- Architect (2026-12-31): a text a pattern gave up on counts as a secret, kind `unread`: it is not stored, and whoever wrote it is told that it could not be checked. Every reading in the file goes through `ws_keeper_reading()`; `tests/site_keeper_reading_test.php` holds it to that.

## What does a refusal say?
- The panel puts the sentence under the field and keeps what was typed. The API answers 422 `memory_not_kept` with `field` and `kind`; other faults stay 422 `validation_failed`.

## Where is each line drawn?
- Password: after its word (Turkish, English, German, French, Spanish, a few more) and a colon, `=` or "is"; right after the word only a value with a digit. After a colon a single word counts, unless it is a rule, a state or a method ("required", "zorunlu", "bcrypt"). Not caught: a plain word after "is", a passphrase of several words, the value before the word.
- Key: a provider's prefix, or 16 characters and more of letters and digits after "API key", "token", "secret". A provider this software connects to belongs in the list with its prefix. A long value with nothing beside it stays: a checksum and a commit look the same. A public `pk_` key stays.
- Card: a scheme's first digits, its length and the check digit, in one piece or in a card's groups; other digits beside it, before or after, do not hide it. Left: a valid IBAN, a valid GTIN-14, four round prices, digits in an address, one piece after "order", "tracking", "account".
- E-mail: not `example.com`, a picture's `@2x`, `git@host:`, a package's `@version`.
- Phone: a country's code, a word such as "Tel" before it, or a national number's groups; in one piece only 05… and 07… of eleven digits. A number after "order", "SKU", "VAT", "Vergi no" stays.

## What about a record stored earlier?
- It stays readable and nothing deletes it. A write that changes its title, text, tags or project is refused while the new words hold such a thing; pinning it or giving it an expiry is not (`ws_memory_words_changed()`), nor is a repeated identical write.
- A flow box's notes are one record: an old line with an address in it keeps the box from adding notes until a person takes the line out.
- System Status' tile "Workspace Memory" (`pg_memory_secret_status()`) counts such records: the newest 2,000, one second at most ("At least n" when some were not read). Three numbers, general, channels', people's own; no title, channel, person or value. Grey rows, yellow, not scored; no tile while there is none.

Related: docs/memory/workspace/channel-memory-kinds.md, docs/memory/workspace/channel-memory.md, docs/memory/platform/system-status-check-rules.md
