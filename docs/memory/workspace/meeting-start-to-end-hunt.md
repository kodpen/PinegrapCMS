---
name: meeting-start-to-end-hunt
description: Bug hunt of a meeting from its invitation to what follows it (2026-12-23, #18933): moved and late notices, the drawers' last day, /meeting's people, the note's action items; read clean, left
---

## What was the area?
- One meeting followed through `ws_events`: the drawer "Add to the plan", `/meeting`, My calendar's repeating plan, the notice before it starts, the `.ics` address, a booking at the same hour, the meeting note and "Bring to a channel" (`meetings.php`).
- A plan item has no answer (accept, decline), no invitation notice and no weekly repeat; a repeat is a person's own plan. None of these is a fault.

## What did it fix?
- A meeting moved after its notice went: the old "Starting soon" line stayed, and while unread it took in the notice at the new time (`ws_notify()` writes one line for the same thing), so nobody was told. `ws_meeting_link_set()` takes the lines away when it arms the item again.
- Somebody added after the notice went was never told; now at the save, while the meeting is not over. The line of somebody taken off goes (`ws_meeting_notice_people()`).
- A repeating plan's reminder was swallowed the same way by last week's unread one (`workspace-personal-plan-repeat-edges.md`).
- A one-day meeting or plan moved to an earlier day in its drawer stretched over every day between; "Add to the plan" moved to a later day was refused (`workspace-plan-drawers-look.md`).
- `/meeting` left a username typed after @ in the title, uninvited, and its channel line named people outside the team (`workspace-command-plan-items.md`).
- "Bring to a channel" dropped an action item's hour and labels, and gave a row with a typed @username to the person bringing it. `ws_meeting_action_task()` reads a row as /task does.
- The tags of the tasks made were laid on the note's text as read before the tasks were written, over words saved meanwhile. `ws_meeting_note_mark()` reads the note again and marks only rows that still say the same; on a conflict it tries again, three times in all.

## What read clean?
- Tried: a meeting past midnight, one on the day the clocks change, a second "Bring to a channel" (rows marked as done), both drawers at 1,440 and 390 px, light and dark.
- Read: the notice's moment (absolute, so a clock change moves nothing), its claim, a member who left the team; the calendar address's plan items (UTC times, one UID an item); a plan item as busy time in the booking link and New booking; today's cards.

## What was left?
- A deleted meeting's line counts on the inbox badge until the inbox is opened: `ws_event_delete()` leaves it (#18966; `schedule.php` was held).
- A row changed while its task is made gets no tag, so it can be brought again.

## What if two people bring the same note over? (#22971)
- `ws_meeting_note_bring()` holds a lock on the note (`GET_LOCK`) and reads it again: the second one is told, and nothing is written twice. Before, every task and decision came twice.
- The list sends `seen`, a mark of the rows it was drawn from (`ws_meeting_rows_mark()`). A note edited since is refused (field `changed_meanwhile`) and the drawer draws the list again; before, a line put in above made the row numbers bring other rows than the ticked ones.
- A meeting without a video link has no notice, by design (`workspace-task-reminders.md`).

Tests: `tests/workspace_meeting_story_test.php`, `tests/workspace_meeting_bring_once_test.php`.

Related: docs/memory/workspace/workspace-task-reminders.md, docs/memory/workspace/calendar-feed-hunt.md, docs/memory/commerce/booking-links-hunt.md
