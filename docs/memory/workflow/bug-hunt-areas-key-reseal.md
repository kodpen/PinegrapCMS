---
name: bug-hunt-areas-key-reseal
description: Bug hunt of Reset Encryption Key's reseal (includes/fn/reseal.php, 2026-12-06): the three faults it fixed and what read clean
module: reseal
---

## What did the hunt read?
- `includes/fn/reseal.php`, the reset block of `includes/settings/security.save.php`, the labels and summary in `includes/fn/encryption_key.php`, every writer that seals with the site's key, and `tests/reseal_test.php`.

## What did it fix? (#13871)
- A row changed between the run's read and its write: the guarded UPDATE matched no row, yet it was counted done, and a value sealed with the old key by a request that started before the new key was written stayed under it. `pg_reseal_row()` now reads the row again and seals its current value, three tries at most; a value under the new key is skipped, a deleted row counts as nothing, a write that fails counts as failed.
- The run could stop halfway (time limit, closed tab, a fatal `db_items()` read) with the rest under a key already gone. `pg_reseal_keep_running()` lifts the time limit and ignores a user abort; rows are read with `db_q()` and streamed, a failed read is logged and the next entry runs.
- The save's notice named the `event_tickets` and `ad_conversions` areas by code name: both have labels now, and a test asks a label of every registry area.

## What read clean?
- Every value sealed with `encrypt_string_with_iv()`, `pg_connect_seal()`, `pg_gateway_secret_seal()` or the card cipher in a table has a registry entry; the shapes match each writer.
- The 32-character new key never reaches the card cipher's "too large" stop.

## What was left as it is?
- A gateway secret of 42 to 47 characters still in the first sealed form (`pgenc1:`) in a 100-wide column is written back plain on a reset, as `pg_gateway_secret_for_save()` documents; rare, and readable.
- A value written with the old key after the run passed its row stays under it; Workspace mail already queued keeps its sealed SMTP password and fails if sent after a reset.
- HMAC-signed links (support requests, form subscriptions, prototype passes) stop working after a reset; the key reset card names only signed-in devices.

Related: docs/memory/platform/encryption-key-reseal-registry.md, docs/memory/workflow/bug-hunt.md
