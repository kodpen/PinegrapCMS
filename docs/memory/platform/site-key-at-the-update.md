---
name: site-key-at-the-update
description: Every site has its own ENCRYPTION_KEY: the update sets one where none is, a new installation never ends without one, and an existing key is never changed by either
module: encryption_key
---

## When does a site get its key?
- Every site has its own key (`ENCRYPTION_KEY` in `data/config.php`); the update sets one where none is. A key that is there is never changed by an update.
- A new installation never ends without a key.

## How does the update set it?
- The end of the update (`includes/migrations/runner.php`, after the version is written) calls `pg_encryption_key_first_update()` (`includes/fn/encryption_key.php`). It is a Reset Encryption Key from the empty key: same lock, same define writer, then `pg_reseal_run('', $new)`; never a bare write of the constant.
- `pg_encryption_key_first_set()` answers `has_key`, `held`, `unwritable`, `failed` or `written`. A key found in the file, though this request does not hold it, is `has_key`; a commented-out line is not a key.
- `held`: API applications and OAuth clients that are not revoked, and signed-in devices, cannot be carried over (`pg_encryption_key_first_held()`). The update then writes nothing, and the administrator does it in Settings, Accounts and sign-in, Encryption key, with that card's own confirmation.
- The administrators are told once: an `ops` notification with the code `encryption_key_set`, and a line in the log.
- When the command line runs as another user than the file's owner, the text is written in place, so the web server keeps its access.

## What if the update stops half way?
- `config_text` `encryption_key_first` (JSON `state`, `at`, `tries`) is kept before each part: `wanted`, then `written` before the file, or `held`.
- `pg_encryption_key_first_daily()` (called first by `pg_reseal_daily()`) goes on from it 15 minutes later: `wanted` tries again, a kept state on a site with a key seals the values once more, then forgets the row. One try a day after the first, seven for the sealing.
- The settings card marks `written` too when it sets a first key.

## What did the values need?
- `liveform.class.php` keeps a typed card number as typed on a site without a key, and gives back an unsealed value as it is. The `card` kind of the re-seal takes a value of digits alone as plain at any length: some cards have 19.
- A key line shown on a screen holds a placeholder (`pg_encryption_key_line_example()`), never a generated key: the Site health answer is kept in a cache.

## How is it tested?
- `tests/encryption_key_first_test.php`.

Related: docs/memory/platform/encryption-key-config-write.md, docs/memory/platform/encryption-key-reseal-registry.md, docs/memory/core/sealed-values-daily-reseal.md
