---
name: activitypub-exact-addresses
description: How the Fediverse compares an account's address and a note's: six exact columns, the host in lower case, the path as it is; what the step does with rows stored with capitals in the host
module: activitypub, activitypub_inbox, activitypub_outbox, activitypub_moderation, activitypub_comments
---

## How are two Fediverse addresses compared?
- Owner (2026-12-25): exactly. `/users/jose` and `/users/josé`, or `/users/bob` and `/users/Bob`, are two accounts among followers, reactions, comments, blocks and deliveries (#20879). Before, the second took the first one's row, and an Undo or a block of one removed the other's.
- `utf8mb4_bin`: `ap_followers.actor_id`, `ap_reactions.actor_id`, `ap_blocks.value`, `ap_outbox.inbox`, `comments.remote_actor`, `comments.remote_id`. Every other column of these tables folds case and accent.
- A host has no letter case: `pg_ap_address()` writes scheme and host in lower case and leaves the rest. Every value written to or looked up in the six columns goes through it. The remote document is asked for, and the Accept is written, with the address as the sender wrote it.
- An account and a note are compared by their exact address by the edit and the Delete of a note, a block, a Delete of the account, the personal data export and the erasure.

## Is one of the six columns joined to another?
- No query joins them. A new join needs `utf8mb4_bin` on both sides, or the index is not used.

## What happened to rows stored with capitals in the host?
- Step 11.0.420 writes them over in lower case, on every run: a restore or `pg_exact_columns()` may have made the column exact before. A reaction's `reaction_key` holds the actor's address and is made again. A row whose lower-case twin is there goes.
- An address with `?` directly after its host stays as stored.

- `comments` is copied only where the version's earlier shape ran, by 11.0.392 in one ALTER, else by 11.0.420 once a column. The latter, 500,000 comments 13.6 s on MySQL 8.0, 2.3 s on MariaDB 10.11 (database in memory). A site coming from 2026.4.10 gets both columns exact at once.

## When does blocking say "was already blocked"?
- `pg_ap_block_add()` answers `ok` (it is blocked now) and `written` (a row was added). The unique key reads the first 191 characters: another long address refused by it answers `ok` false, and nothing is removed.

Related: docs/memory/platform/activitypub-moderation.md, docs/memory/platform/activitypub-inbox.md, docs/memory/core/address-columns-exact-collation.md
