---
name: contact-import-group-joins
description: Contact, user and platform (Shopify, Squarespace, Wix) imports announce the group joins they write, once a group after the file or run slice (architect 2026-12-13)
module: contacts
---

## What does an import announce now?
- Import Contacts (`import_contacts.php`) and Import Users (`import_users.php`, "Select Contact Groups to Import into") gather the group rows written for each new contact, and in Import Contacts for a known one that joins (`contact-import-member-update.md`), (`pg_contact_import_joins_add()`, pure, `includes/fn/contacts.php`) and, after the whole file, call `pg_contact_import_announce_joins()`: one `pg_announce_contact_group_members()` a group.
- The platform importers' contact writer (`includes/import/write_contact.php`, Shopify, Squarespace and Wix contact files) holds each new contact's tag group rows (`pg_import_contact_joins_hold()`, a dynamic group is still skipped); `pg_import_run()` (`includes/fn/importers.php`) calls `pg_import_contact_joins_announce()` after its loop, before the lock is let go: `pg_contact_import_announce_joins()` on the held joins, which empties the hold.
- That seam gives one `contact_group.members_changed` webhook a group, one `contact_group.joined` flow event a contact, and the "joined a group" campaign profiles (`pg_contact_group_joined_heard()`).
- Architect (2026-12-13): an import announces the joins it writes, as `contact_group.joined`, so "joined a group" campaign profiles and flows start for imported contacts; the import screen says so.

## Who is not mailed?
- An import run is worked in slices of a few seconds across requests (the screen's polls, the general job), so the platform importers announce at the end of each slice, not once after the file: a group with joins in three slices gets three announces, each contact still once. Chosen because the held joins live only for the request; keeping them in the cursor file would lose them when a run fails.
- The announce runs after every row of the file or slice, so the import's `opt_in` rows of 0 (`pg_contact_import_list_opt_outs()`, `pg_contact_import_keep_list_opt_outs()`) are there first: a commercial profile skips a contact opted out of the list (`auto-campaign-group-opt-out.md`) or with `contacts.opt_in` 0.
- A person already mailed through another contact of the group is not mailed again when the file is imported again (`contact-group-joined-once.md`).
- A profile mails only what it already would for any door; no new mail kind. A file of thousands is as a rule recompute pass: one count of enabled profiles for the group first, then one `create_auto_email_campaigns()` an address; flow events are worked off by the event run's batches.

## What does the screen say?
- Both import screens show under "Select Contact Groups to Import into": "The contacts put into a group start the campaign profiles and Workspace flows that follow joining it."

## Why?
- The contact groups bug hunt (#15332) found that neither importer announced its joins, unlike every other door (`audiences-door-join.md`). Fixed in #15372; the platform importers' contact writer in #15382.

## Tests?
- `tests/contact_import_joins_test.php`: the pure gathering, a scan that both importers gather after the insert, announce once after it, and show the help line; the writer's hold and take, and a scan that the writer holds after its insert and `pg_import_run()` announces once after its loop.

Related: docs/memory/core/contact-groups-opt-in-hunt.md, docs/memory/workspace/contact-group-joined-event.md
