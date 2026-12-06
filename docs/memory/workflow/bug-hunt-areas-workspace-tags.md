---
name: bug-hunt-areas-workspace-tags
description: Bug hunt of Workspace tags (refs.php, 2026-12-05, PR #13591): five faults fixed in how tags and a record's Workspace drawer are drawn and searched, what read clean, issue #13594
---

## Which area was read?
- People, departments and site records written into a message or attached to a task, and how each reader sees them: `includes/workspace/refs.php` whole (types and prefixes, tokens and their sign, typed @name mentions, `ws_refs` writers and the note/row backfill, `ws_refs_resolve()` kind by kind, the picker's `ws_ref_search()`, the record's Workspace drawer `ws_record_refs()`).
- Tests: `tests/workspace_record_tags_test.php` (new), with the existing mentions, item tags, ref sources, tag card, file search and cart quote tests.

## What did it fix? (#13591)
- An order tag lost its customer when the order's billing company was NULL (the column allows it): `NULL !== ''` chose the empty company. `ws_order_ref_customer()` (pure) reads NULL as empty.
- A contact tag drew a blank chip for a contact with only an e-mail address and a NULL company, and dropped the address beside a name: `ws_contact_ref_text()` (pure); the address is no longer shown twice, and a contact with nothing known reads "Contact".
- A record's Workspace drawer listed a mention in a direct message under an empty "#" name (a direct message's row has none): `ws_record_ref_where()` (pure) names it by the other person, else "Direct message", under a lock.
- The drawer named a message's writer by `sender_id` alone, so an application's, a guest's or an e-mail's message named the team member with that user id: `ws_record_ref_sender()` (pure) reads `sender_kind` as the channel view does; a system line names nobody.
- The `#` picker read every digit typed as a number: "Q4 report" found task 4 and an order search for the company "A101" only order 101. `ws_ref_search_number()` (pure) reads a number only when a whole number (or #number) is typed, as the cart quote search did; up to 20 digits for order numbers.

## What was read and found clean?
- Sign and type pairing (`ws_tokens_normalise()`), the typed @name rules (code spans, addresses, e-mail, everyone, a name two people share, people who do not read the channel), `ws_refs_store()` skipping applications, the note and row writers and the backfill cursor.
- Every kind's right in `ws_refs_resolve()`: records without the right show the kind alone (an order its number, as `workspace-module-decisions.md` decides), contacts by group, files and pages by folder, calendar events by calendar, bookings by agenda, plan items by board, tasks, channels, gone records.
- The drawer's channel, task, note and table row gates.

## What was left, and why?
- File manager "Where used" (`ws_file_usage()`, files.php) named a direct message's group with an empty name too: outside the hunt's file, fixed under issue #13594 (`workspace/workspace-file-where-used.md`).
- A file tag pointing at a private channel's attachment shows staff its name with a link the address gate (`workspace-file-address-gate.md`) refuses; the writer chose to name it, so not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-tag-card.md
