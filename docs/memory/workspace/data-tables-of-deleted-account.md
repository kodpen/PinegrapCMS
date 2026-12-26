---
name: data-tables-of-deleted-account
description: Who gets a person's own Data tables when their account is deleted - hand over or delete at every door, the API's fields, an erasure, tables left by earlier deletions
module: user_tables_left
---

## What becomes of a person's Data tables when the account is deleted?
- Owner (2026-12-26): a manager takes the tables over, notes are deleted. The one who deletes answers for each table, "Hand over" or "Delete"; nothing is chosen at first and nothing is deleted before every table has its answer.
- Asked for every table of the person's own (`ws_wtable_own_sql()`), private or shared. A channel's table is the channel's and stays; one in the bin goes with the bin.
- New owner: an active member of the team, Manager or above, the one who deletes included (`pg_user_tables_takers()`), with room for them (`ws_wtable_take_room()`).
- Handed over: columns, rows, views, files, shares and what the site shows stay; a private one arrives private. A flow that reads it is not taken over with it (`gone-person-flows.md`, `flow-owner-takeover.md`).
- "Delete" of one that is shared or that the site shows says what goes with it (people, channels, pages) and needs its own tick.

## Which doors ask?
- Edit User and Delete Selected: the page "What becomes of the tables?" (`pg_user_tables_answered()`), before a subscription is cancelled. The dialog before it says how many tables are asked about.
- API `DELETE /users/{id}` and its POST twin: `tables_hand_over`, `tables_delete` (ids; separated by commas in the address), `tables_to`, `tables_delete_used` (the tick). Without a whole answer 422 `tables_unanswered` names each table and nothing is deleted; the dry run lists them in `tables`.
- Deleting submitted forms with their contacts removes only accounts never used; one with a table is not, and stays.
- Nobody deletes their own account in the panel or the API, so no door asks the person themself.

## How is it written?
- Before `pg_user_delete()`: `ws_wtables_take()` (`includes/workspace/wtable_takeover.php`), one conditional UPDATE on the old owner a table, so of two people one gets it. After it: `pg_user_tables_delete()`, which leaves a table that got another owner meanwhile.
- Site Log: "workspace table (…) was taken over; its owner was …". Bell: one row `wtable_taken` to the new owner, naming the tables; none when they are the one who deletes. Nobody else is told.

## And at an erasure of personal data?
- Private tables are deleted (`core/account-own-workspace-rows.md`). A shared one, or one the site shows, stays, goes on being drawn on the site (tried: a visitor's Data widget is the same before and after) and waits in the list below.

## What of tables left by earlier deletions?
- The Data screen shows a Manager and above a hint, "Tables of deleted accounts that nobody can open", with a view (`?view=left`, action `tables_left`) to hand over or delete them; one without a choice stays. Until then a table opens to nobody. No job deletes one.

## What does the person know?
- On a table of their own: "If your account is deleted, a manager can take this table over." A channel's table has no such line.

Tests: `tests/user_tables_left_test.php`, `api_users_test.php`.
