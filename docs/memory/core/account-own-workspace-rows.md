---
name: account-own-workspace-rows
description: What only one account had in the Workspace and goes with it when the account is deleted or its person erased - profile, inbox, reads, choices, shares, notes, Data tables
module: user_write, privacy_own_tables, user_left_behind
---

## Which rows go with an account, at a deletion and at an erasure?
- Architect (2026-12-26): both take all of the person's own rows. The list is `pg_user_doors_close_queries()` (`includes/fn/user_write.php`), run by `pg_user_doors_close()` from `pg_user_delete()` and from the erasure's account step; `tests/privacy_engine_hunt_test.php` holds the two together.
- By `user_id`: `ws_profiles`, `ws_inbox`, `ws_mail_reads`, `ws_mail_reminders`, `ws_message_hides`, `ws_assistant_memory_choices`, `ws_canvas_consents`, `ws_department_members`, `ws_holiday_feeds`, `ws_time_rates`; `ws_standing_leaves` by `given_by` too. By target: `ws_flow_shares` and `ws_wtable_shares` with `target_type = 'user'`.
- They run after `ws_channels_user_deleted()`: leaving reads the profile and can still write an inbox line for the account.
- `ws_channel_memory` by `user_id`: their own assistant memory, never a channel's or the general one (`person-assistant-memory-privacy.md`).

## Which look like theirs and stay?
- A row somebody else reads or uses: team roadmap templates (`workspace/workspace-roadmap-templates.md`), an inbox line of another person where they are only the actor, a holiday calendar with `user_id = 0` (the site's; so no query runs for account 0).
- Check that before a table is added to the list.

## What happens to their notes?
- Owner (2026-12-26): notes nobody else can open are deleted for good, with the account's deletion too: nobody could ever read them again. `pg_privacy_own_notes_erase()` does it from both doors (`erasure-own-notes-profile.md`).
- Edit User's Delete and the users list's Delete Selected say it before the delete: "Notes nobody else can open are deleted for good: 3." The count asks the deletion's own condition. The `/users` API says it in its description.

## And to their conversations with the assistants?
- They go whole at both doors: `core/own-talks-of-an-account.md`.

## And to their Data tables?
- Owner (2026-12-26): at an erasure the tables nobody else opens are deleted, like the notes; at an account's deletion the one who deletes answers for each (`workspace/data-tables-of-deleted-account.md`).
- `pg_privacy_own_tables_erase()` (`includes/fn/privacy_own_tables.php`), entry `ws_wtables` of `pg_privacy_erase_tables()`, "Own data tables" in the dry run; one in the bin goes too, with columns, rows and shares (`ws_wtable_delete_final()`).
- A table stays when it belongs to a public or private channel that is there, is shared with a channel or a person who is there, or has any site access above Nobody: a page may show it.

Tests: `tests/user_delete_doors_test.php`, `tests/privacy_own_tables_test.php`.

Related: core/personal-data-erasure.md, core/user-delete-question.md, workspace/gone-person-work.md
