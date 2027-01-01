---
name: leave-given-twice
description: A leave over days the person is away on already is refused (every writer, same words), and the inbox line about a removed or shortened leave names only the days that became free
---

## What if the person is away on those days already? (#24046)
- Architect (2027-01-01): a leave that makes nobody away on a day more is not written. `ws_event_save_check()` refuses it (`ws_leave_covered_refusal()`, field `start`) when every day of everybody it names is covered by their other leaves, a department's and the company's too; "… is already away on …" per person. Panel, `/away`, API, its dry run and assistants get the same words; Site Settings asks before the pane is written, so the drawer stays open.
- It tells no more than the assignment warning does, and is asked after every right.
- One of several people not away on one of the days: written as ever. A holiday covers nothing; a leave by the hour (old rows, a leave is now always whole days) covers only its whole days.
- A leave being changed is not compared with itself, and is refused only when it takes in a day or a person it did not have: one of two that stand can be made shorter or given another title. Doubles from before stay.
- Known limit, accepted (architect, 2027-01-01): two saves of the same leave at the very same moment may still both be written. Tried over the Site API: 6 of 8 pairs were (2027-01-01).
- Before, two people gave the same day, two leaves stood, and removing one told the person the leave was gone.

## Which days does the line about a removed or shortened leave name?
- Only those the person is no longer away on (`ws_leave_freed()`): "… removed your leave: <free days>", "… changed your leave: No longer away: <free days>", a moved leave its new days too. No other leave over the days lost: the line is as before, with "(was …)".
- No day free, none added, same title and note: nobody is told (`ws_leave_untold()`), and an unread "changed" line goes.
- Counted from the days the reader last knew (an unread "changed" line), also for a removed leave.
- Whoever entered the leave reads the same of the person who removed it, unless they may not plan for that person any more: then the whole leave, as another leave is not theirs to know.

Tests: `tests/workspace_leave_given_twice_test.php`, `tests/workspace_person_leave_hunt_test.php`. Related: [[leave-corrected-and-told]], [[working-calendar-person-leave]].
