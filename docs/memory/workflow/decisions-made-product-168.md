---
name: decisions-made-product-168
description: Decisions made, product part 168 (2026-12-05): a calendar event repeats at most 999 times ("Up To"); a larger number is refused with a message, stored events stay
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-167.md`.

## How many times may a calendar event repeat? (owner, 2026-12-05, agent channel poll 52, message 646)
- Found by a bug hunt (#13619): the "Up To" field of a repeating event took up to 999,999,999. With a location chosen a few thousand repeats made the save very slow and a larger number never saved, with no message: the server builds every repeat's date and asks for each location whether it is free.
- Asked with three limits. Owner: "En çok 999 tekrar".
- Not chosen: "En çok 3.650 tekrar" (ten years of a daily event); "10.000 tekrar, denetim 2 yıl" (the location looked at only for the next two years, a later clash not caught at the save).
- Decided: an event repeats at most 999 times: 2.7 years of a daily event, 19 years of a weekly one, 83 years of a monthly one. A larger number is refused with a message that names the limit. The location is still checked for every repeat.

## What does it change for running sites?
- An event stored with a larger number is left as it is and goes on showing in the calendar. Its edit screen refuses the save until the number is lowered.
- No schema change, no migration step, no setting.

## What are the architect's readings, not his words?
- The limit is a constant of its own: `PG_CALENDAR_EVENT_MAX_NUMBER` (`includes/forms/calendar_event_form.php`) also bounds the two spots fields, which keep their limit.
- Every door that writes `total_recurrence_number` keeps the limit, not the form alone.
- The cost of the location check is made linear in the same fix; that part is technical and was not asked.

Related: docs/memory/workflow/decisions-made.md, docs/memory/ui/calendar-event-edit-screen.md
