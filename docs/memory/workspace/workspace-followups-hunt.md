---
name: workspace-followups-hunt
description: Bug hunt of Workspace follow-ups (followups.php, Remind me on the customer card and Hot Contacts, the API route, the jobs' calls, 2026-12-19): one fault fixed, what read clean, what was left
---

## What did the hunt of Workspace follow-ups fix?
- `$once` was a look-up followed by an insert: two requests at once ("Make a task" on Content review pressed twice, two runs of the quote expiry or overdue job) both found no open follow-up and both opened a task. Now both run under a lock named after the record (`workspace-followups.md`); tests/workspace_followup_hunt_test.php.

## What read clean?
- Days: `2026-02-30`, `31.04.2026`, `2026-2-3` and a two-digit year are refused with "Write the date as day.month.year."; spaces around a day are trimmed; empty is "A follow-up needs a day.". The day is read in the site's zone (init.php sets it), as the reminder job reads it.
- Times: `24:00`, `9:5` and `09.30` are refused. `remind_minutes`: `"0"` is at the due time, `-5` and more than 60 days are refused, null is no reminder, left out is 0. A reminder whose moment has passed on a task due later today goes at once.
- Tags: id 0, a negative id, a type that is not a record kind are dropped; a follow-up with none left is refused. A bad tag beside a good one leaves the good one. A record tag is resolved per reader, so the task never shows a record's name to a reader without the right; the titles the callers write name a channel or a number, never the customer.
- Titles: empty or spaces fall back to the caller's title or are refused by the task check; over 255 characters is cut there; HTML is stored as text and escaped where it is drawn.
- `$once`: done and cancelled tasks do not count; the tag is compared by type and id in `ws_refs`; an open task in an archived channel still counts (it stays its person's task and is still reminded). Editing the task keeps its record tag.
- A channel the person can no longer write in is dropped and the task is theirs alone; the callers that pass a channel name only that person. A dry run writes nothing (task, tags, reminder, events).
- A job's user who was disabled or taken out of the team: the task check refuses them as an assignee, so nothing is opened.
- Customer card: a channel about no customer, an archived channel, a reader who may read but not post, a direct message; the panel action and the API route give the same refusals, and the panel action is behind api.php's form token. Hot Contacts: contact 0, a deleted contact or one outside the reader's groups is "The contact could not be found."; with the Workspace off the button is not drawn.
- The form (workspace_customer.js): the week-ahead day across a month end and a clock change, an empty time, a refusal shown with the form kept, the save button held during a save, the button only where the reader may post.

## What was left?
- None opened as an issue.
