---
name: user-held-records
description: Edit User's questions before deleting or disabling - each count a link to its records (user_held.php, My Tasks by person), tasks in channels the editor is not in, flows of others that name the person
module: user_held, user_left_behind
---

## Where does each count in the two questions lead?
- Open tasks: My Tasks, "Everyone", kept to the person (`workspace_tasks.php?person=5&agents=1`; `workspace/workspace-task-filters.md`).
- Bookings, customer visits, running flows, flows of others, scheduled messages, campaigns, applications: the screen `user_held.php?id=5&kind=visits`, one kind at a time. The Work Calendar and the booking agenda show one month and the other lists have no filter by person, so none of them could show just the records counted.
- Submitted forms whose Form Editor the person is (`records`): the Submitted Forms list with its Form Editor filter, where the bulk "Form Editor" gives them all to a colleague (`pg_user_edited_records_link()`). The filter finds part of a username, so there is no link when it would show others' records.
- Notes and tables only the person can open: plain words, as no list can show them to anybody else.
- The count and the rows read one condition, `pg_user_left_behind_queries()` (`includes/fn/user_left_behind.php`): a changed rule goes there.

## How are the links drawn?
- `data-confirm-links` on the button: JSON pairs of words and address (`pg_user_left_behind_links()`); `pgConfirm()` turns those words of its message into links (`pgConfirmLinked()`, `backend.src.js`). They open a new tab, so the question and what was typed on Edit User stay.
- The words come from `pg_user_left_behind_phrases()` for both the sentence and the link, so they always match.

## What does an editor see of what they may not open?
- A task in a channel they are not in: counted, said ("3 (1 of them in channels you are not in)"), not on My Tasks. All of them so: no link.
- A flow they do not reach: a row "A flow you cannot open", with its owner under "Flows of other people that name this person". A scheduled message in such a channel: "In a channel you are not in", with its date.
- Outside the Workspace's team, or with it switched off: the Workspace's counts are plain words; flows still open for the team, as they run without it (`pg_user_held_open()`).
- `user_held.php` asks the rights of Edit User: manager area and a higher role than the person's.

## Which flows name a person?
- `ws_flows_naming()` (`includes/workspace/flow_people.php`): running flows of others whose version in use gives the person a task (or falls back on them), an approval, a notification or a digest, or puts them in a lead's channel. The boxes' keys are those of `ws_flow_template_setting_keys()`.
- Not named: a draft, a paused flow, an older version, a role, a department, a variable. Architect (2026-12-25): a flow is never taken over; its owner changes it.

## How is the work handed over?
- "Hand over the work" gives the open tasks and the visits to one colleague: `user-hand-over.md`. Both questions end with a link to it (`hand_over` of `pg_user_held_ways()`).

## What is not covered?
- The users list's Delete Selected names these counts in its notice after the deletion, without links; there is no bulk disable.

Tests: `tests/user_held_test.php`, `tests/user_left_behind_test.php`.

Related: docs/memory/core/user-delete-question.md, docs/memory/workspace/employee-leaves-hunt.md
