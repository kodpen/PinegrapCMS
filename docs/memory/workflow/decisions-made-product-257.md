---
name: decisions-made-product-257
description: Decisions made, product part 257 (2026-12-19): a booking is marked No-show or Done only after its start; cancelling a booking that is over sends the customer no mail
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Do a booking's status moves wait for its time? (owner, 2026-12-19, agent channel poll 316, channel message 4315)
- Before: a booking whose start was still ahead could be marked No-show or Done (Done announces `booking.completed`), and a booking already over could be cancelled, which mailed the customer a cancellation (`ui/booking-agenda-hunt.md`, #16594).
- Offered: tied to the time; as it is. Owner: "Saate bağlansın".
- So: No-show and Done can be set only after the booking's start. A booking that is over can still be cancelled, as a correction of the record, and the customer gets no cancellation mail; cancelling one not yet over mails as before. No schema.
- The architect's, not his (channel message 4347, the answer under the poll): one server check that the screen, the API and every other writer read; the buttons are drawn closed with the reason before the start; times are compared in the booking's own time zone.

Related: docs/memory/ui/booking-agenda-hunt.md
