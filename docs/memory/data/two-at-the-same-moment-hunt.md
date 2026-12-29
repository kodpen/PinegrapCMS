---
name: two-at-the-same-moment-hunt
description: Bug hunt (2026-12-29) of two things at one moment: lists saved twice, stock notice, channel clear, poll option voted for while taken out; pg_turn_take(), race counts, what read clean, what was left
module: turn
---

## How does a save wait for another save of the same record?
- `$turn = pg_turn_take('<list>:<id>')` before the first read, `pg_turn_give($turn)` after the last write (`includes/fn/turn.php`, loaded by `require_once` where it is needed). It is a named database lock, so it works on MyISAM, and a request that dies frees it with its connection.
- It waits at most 10 seconds (`PG_TURN_WAIT`) and then goes on without the turn: a save is never refused for it.
- Never take a turn inside another named lock: MySQL before 5.7.5 drops the first one.

## Which lists lost rows when two people saved one record? (#23530)
- They were saved as "insert the new rows, delete the older ones"; two saves deleted each other's. Of 300 records saved by two processes at once, those left with no row at all: event people 273, department members 267, personal plan people 289, site people of a data table 297, countries of a store zone 300, contents of a bundle 254, browse fields of a form list view 274. The later save now wins, whole: 300 of 300 each.
- The same list saved twice doubled its rows: 264 of 300 zones, 290 of 300 form list views.
- After the mend also 300 of 300 on MyISAM tables, the form list view apart (InnoDB only).

## What else failed and was mended? (#23530)
- A stock notice, or the waiting list of an event date, asked for twice at one moment was stored twice (292 of 300), so the visitor got two mails. The turn is per e-mail address.
- "Clear" of a Workspace channel pressed by two people made two versions of one number (299 of 300 channels).
- A poll's option taken out while somebody voted for it: `workspace/poll-vote-write.md`.

## What read clean?
- Updates of one record through the API (`api_update_lock()`), Workspace writes with a `send_key`, the settings in `config_text`, a mailbox's fetch and server settings (written only while unchanged), theme CSS (`pg_file_write_whole()`).
- The caches of `includes/fn/system_status.php` are written plainly, but a half file reads as "no cache".
- One session's requests wait for each other in PHP, so a double click in one browser is no race; two devices, people, API calls or jobs are.
- Read by earlier hunts: `core/pressed-twice-hunt.md`, `commerce/two-buyers-same-moment-hunt.md`, `ui/two-people-one-record-hunt.md`, `platform/job-scripts-hunt.md`, `core/mail-queue-sending-hunt.md`.

## What was left?
- Needs a unique key: names looked up and then inserted (pages, contact groups, products, short links) and a watcher added twice. Read, not raced.
- `ws_mail_rules_write()` and `ws_mail_box_save_write()` write a mailbox's whole settings: a rule added in the milliseconds of another save is lost. Read, not raced.
- `pg_iys_state_save()` merges its cursors by read then write; its job runs once at a time.

## How is it tested?
- `tests/two_saves_one_list_test.php` with `tests/helpers/two_at_once.php`: the second save starts at a chosen statement of the first; `waited` or `met` says which happened.

Related: docs/memory/platform/list-replace-keeps-old-rows.md
