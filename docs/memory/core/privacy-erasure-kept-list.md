---
name: privacy-erasure-kept-list
description: What a continued personal data erasure finds its records by: the ids written down when it began, the lists nothing else finds again, the Fediverse account, the order in which a comment goes
module: privacy, privacy_erase_state, comment_delete, activitypub_moderation
---

## What does a continued erasure find its records by?
- By the list written down when it began: `pg_privacy_erase_start()` keeps every `*_ids` list of the scope and the address tokens; `pg_privacy_erase_scope_kept()` puts them back.
- An entry that finds by an address or a number instead is read anew from the contact, the account, the orders or the address typed again, so it runs before mark 3.
- What a phone number leads to is kept by its ids too (`pg_privacy_erase_number_ids()`: texts, WhatsApp messages, tickets, feedback): a number is not asked for again, and the contact that has it can be deleted by hand meanwhile.
- A new entry finds by a kept list. `test_privacy_erase_continues_from_what_is_kept` fails on a key the state does not keep.

## Which lists does nothing else find again?
- `pg_privacy_erase_lone_ids()`: `remote_comment_ids`, `ap_follower_ids`, `ap_reaction_ids` (`pg_privacy_fediverse_ids()`: the account's address is not kept) and `request_ids` (`pg_privacy_erase_request_ids()`: the requests' section runs after the contact, the account and the address have gone).
- So are the `number_*_ids`. A state over 60,000 bytes leaves the other lists out one by one until it fits, the longest first (`pg_privacy_erase_ids_to_drop()`); those are read again by the contact, the account or the address.

## What does the screen say of a Fediverse account?
- `fediverse` in the state, `pg_privacy_erase_fediverse_text()`: `listed` says that what the account sent after the erasure began is not in it; `none` says nothing; `''` (no list is known) says the account, if one was given, has to be erased by its own address.
- Nothing is said when the account is typed again, and for an erasure a request asks for, which names no account.

## What of an event announced while the erasure runs?
- The webhooks' queue and what the flows hold (`pg_privacy_erase_flows_again()`: events, queued starts, runs) are read and written once more right before the contact and the account go (`pg_privacy_erase_steps()`, mark 3): afterwards nothing says who is meant.
- The rows of the second look are not in the report's counts. A new queue that keeps what an event carried needs a step there too.

## In which order does a comment go?
- Its bell rows and likes first, the comment last (`pg_comment_delete()`, `pg_ap_remove_comments()`): only the comment leads to them.

Related: docs/memory/core/privacy-erasure-can-be-finished.md, docs/memory/platform/activitypub-moderation.md
