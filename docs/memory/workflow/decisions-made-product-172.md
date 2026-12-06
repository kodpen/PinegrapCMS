---
name: decisions-made-product-172
description: Decisions made, product part 172 (2026-12-06): a volunteer's check-out is not taken in the first 5 minutes after the check-in, on the scan page, the Hours tab and in the write
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-171.md`.
- This one is the architect's, a technical choice; it was not asked of the owner.

## Can a volunteer check out right after checking in? (architect, 2026-12-06, agent channel message 774, #13883)
- Found by a bug hunt: after "Check in" the scan page reloads with "Check out" where the button was. A second tap a moment later (a double tap, a slow reload) wrote the check-out; only a check-out in the same second was refused. The volunteer could not check out again, and the hours came out as the whole shift (same minute) or as one minute (the next).
- Decided: a check-out is not taken in the first 5 minutes after the check-in (`PG_VOLUNTEER_CHECK_OUT_AFTER_MINUTES`). One pure helper says "may check out now" and three places ask it.
- The scan page (`pg_volunteer_scan_pick()`): in those minutes the checked-in state with its time and no button, then "Check out" as before.
- The Hours tab's row: no "Check out" in those minutes; the pill "Checked in 09:02" stays.
- The write (`pg_volunteer_check_write()`): a check-out inside them changes nothing, whoever sends it.
- Not chosen: asking "Check out now?" before the write. The scan page is one button for a volunteer at a door; a question adds a tap to every check-out for a fault of the first seconds, and a second tap after a slow reload could land on the question's own button.
- With it a check-out can no longer fall in the check-in's minute, so "the whole shift counts" for such a pair goes too.
- A check-in made by mistake stays the coordinator's to put right on the Hours tab ("Did not come").

## What does it change for running sites?
- Nothing stored. Volunteer shifts are new in 2026.11.0, the open version.

Related: docs/memory/workflow/decisions-made.md, docs/memory/core/volunteer-hours.md
