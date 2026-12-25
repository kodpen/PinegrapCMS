---
name: activitypub-exact-addresses
description: How the Fediverse compares an account's address: four exact columns, the host in lower case, the path as it is; what the step does with rows stored with capitals in the host
module: activitypub, activitypub_inbox, activitypub_outbox, activitypub_moderation
---

## How are two Fediverse addresses compared?
- Owner (2026-12-25): exactly. `/users/jose` and `/users/josé`, or `/users/bob` and `/users/Bob`, are two accounts among followers, reactions, blocks and deliveries (#20879). Before, the second took the first one's row, and an Undo or a block of one removed the other's.
- `utf8mb4_bin`: `ap_followers.actor_id`, `ap_reactions.actor_id`, `ap_blocks.value`, `ap_outbox.inbox`. Every other column of these tables folds case and accent.
- A host has no letter case: `pg_ap_address()` writes scheme and host in lower case and leaves the rest. Every value written to or looked up in the four columns goes through it. The remote document is asked for, and the Accept is written, with the address as the sender wrote it.
- `comments.remote_actor` is not one of the four: it keeps the sender's spelling and folds, so a follower is looked up from it with `pg_ap_address()`.

## Is one of the four columns joined to another?
- No query joins them. A new join needs `utf8mb4_bin` on both sides, or the index is not used.

## What happened to rows stored with capitals in the host?
- The step writes them over in lower case, on every run: a restore or `pg_exact_columns()` may have made the column exact before. A reaction's `reaction_key` holds the actor's address and is made again. A row whose lower-case twin is there goes.
- An address with `?` directly after its host stays as stored.

## When does blocking say "was already blocked"?
- `pg_ap_block_add()` answers `ok` (it is blocked now) and `written` (a row was added). The unique key reads the first 191 characters: another long address refused by it answers `ok` false, and nothing is removed.

Related: docs/memory/platform/activitypub-moderation.md, docs/memory/platform/activitypub-inbox.md, docs/memory/core/address-columns-exact-collation.md
