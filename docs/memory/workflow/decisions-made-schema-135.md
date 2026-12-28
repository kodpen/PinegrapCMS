---
name: decisions-made-schema-135
description: Decisions made, schema part 135 (2026-12-28): a booking service gets an optional place, booking_services.place; a booking names it, else the organization address
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-134.md`.

## Which address does a booking name as its place? (owner, 2026-12-28, agent channel poll 611, message 11377, #19134)
- Before: every booking named the organization address as its place, in the e-mails, on the manage page and as `LOCATION` of the .ics file, also one at another branch. Nothing on Settings › Bookings let the shop name another place; a branch could only be written into the service's name.
- Asked with four choices. He chose `Hizmete "Yer" alanı`: an optional place on the service. Not chosen: a switch that leaves the place line out ("Yer satırını kapatan anahtar"), and to look at it after the launch.
- Decided: one new column, `booking_services.place`, `varchar(255)`, NOT NULL, empty by default. A booking names its service's place when that has one, else the organization address as before. A service given at two branches is two services.
- Why the service and not the staff member: the customer chooses the branch when choosing the service, so "anyone" stays inside one branch.
- Shape: one migration step of the open version with `install_add_column()`, the setup SQL the same, run twice. A running site changes nothing until a place is typed.
- Only this column is approved. A place on a staff member, one for each range of weekly hours, or a copy on the booking's row is asked of the owner first.

## How did the architect settle the rest? (architect, 2026-12-28)
- An optional "Place" box in the service's drawer on Settings › Bookings, one line; a line under it says that the organization address is used when it is empty.
- One function gives a booking's place and `pg_booking_message_context()` asks it, so the e-mails, the manage page and the .ics follow without a change of their own.
- A booking shows the place its service has now; nothing is copied to the booking. The organization address and a meeting link's address are read the same way.
- A booking made through a meeting link keeps its meeting address: beside the place in the texts, and `LOCATION` only where there is no place.
- Wherever a service's fields are listed gets the field (the Site API's resource, a change kind). No page for visitors gets a new line in the step.
- It does not hold the release.

Related: docs/memory/workflow/decisions-made-schema-134.md, docs/memory/platform/three-branches-hunt.md, docs/memory/ui/booking-settings-rows.md
