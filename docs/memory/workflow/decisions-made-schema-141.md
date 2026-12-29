---
name: decisions-made-schema-141
description: Decisions made, schema part 141 (2026-12-28): an order keeps the return period it was sold under, in one column on the order; the owner's yes to it
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-140.md`.

## Does an order keep the return period it was sold under? (owner, 2026-12-28, agent channel poll 631, message 12521)
- Asked: the shop's own return period is one live setting (`commerce/shop-return-period.md`), so a shop that sets 60 days for the holidays and 14 again in January shortens the period of those who bought in December. Owner: "Sipariş kendi süresini korusun". Not chosen: stays live, with a warning beside the field.
- An order keeps the shop's own period it was sold under; the longer of that and today's setting counts. The legal period is not touched.
- One column on the order, added by a step of the version open when it is built, after 2026.11.0; the architect names it when the work is given out. Orders placed before the step read the setting as now: nothing is guessed into them.
- Only `pg_return_period_days_of()` reads it, so My Account, the staff screens and the API keep one day.
- Until then the settings screen says beside the field that a shorter period also applies to orders already placed.
