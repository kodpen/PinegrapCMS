---
name: office-inner-site-hunt
description: Bug hunt of an office of forty that uses the site and the Workspace as its inner site for a quarter (2026-12-24): rules to read, requests with a yes, polls, notes, tables, a leaver
---

## What was the path?
- One office followed from the person who asks to the head, the office and a person who may see none of it: a members' area, a rule everybody must have read, a leave request and its approval, a second yes for an amount, a stand-in, a first-day list from a template, a lunch poll with an end, a pinned announcement changed and taken back, meeting notes with tasks, a list of keys as a table with its history, and somebody who leaves.

## What was fixed (#19387)?
- A read receipt asked for before the conversation was cleared stayed on Today, on the dashboard and in the day route for good, as the answer is refused under the floor. `ws_acks_waiting()` leaves out what is at or under `era_floor` before its LIMIT, `ws_ack_set_check()` refuses for every caller, `ws_acks_map()` offers no button, `ws_acks_run()` sends no reminder, and `ws_channel_clear()` reads the reminders already sent (`ws_acks_freeze()`).
- A day written year first (`2027-01-08`), in a meeting note's Due column or after `/task`, stayed in the task's title and the task had no due date. `ws_parse_date_word_lower()` reads it; no such day of the calendar stays text.
- The old dashboard's Waiting on Me card (`widget_28.php`) asked for eight approvals and eight messages and gave their number as the figure, so it stopped at 8 where Today counted all. It asks for as many as `home.php` does and lists eight.

## What read clean?
- Approvals: two people answering at the same moment (rule any and all) give one result and one notice each; a leaver is dropped, the asker is told, and the leaver's own request is still decided.
- Polls: one vote a person from several devices at once; an outsider's vote is refused. A poll past its end closes when somebody next reads the channel, by design.
- The announcement: its pin goes with the delete and the clear, one person's hidden pin stays hidden after an edit, a deleted one leaves no waiting line.
- Meeting notes: five tasks, one for a person outside the private channel, who sees the task and gets a notice that names no channel.
- The team calendar: only the writer takes a plan back; a plan for somebody else is refused to a person who does not lead them.
- A table of keys: a stranger reads nothing, a share brings its notice, a stale save is refused, a disabled account is no holder. A table keeps no history of a row beyond its last change.

## What was left?
- The same fault with approval requests: bug #19429 (`ws_approvals_waiting_sql()`).
- Not walked on a running site: the members' pages, the leave form, the stand-in and mails (`mail-away-hunt.md`, `folder-access-readers-hunt.md` cover their parts).

## Where are the tests?
- `tests/workspace_acks_test.php`, `tests/workspace_commands_test.php`, `tests/dashboard_waiting_count_test.php`.
