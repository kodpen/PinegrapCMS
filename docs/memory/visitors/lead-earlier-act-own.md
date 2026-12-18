---
name: lead-earlier-act-own
description: An act that cannot make a lead is no earlier lead act: a booking staff opened in the panel or by the API does not stop the person's later form from making one; the fix and the repair step
module: lead_touch
---

## What is the rule?
- Architect (2026-12-18, agent channel message 3720): an act that the rules never let make a lead does not count as an earlier lead act. A lead is the person's first own act on the site, a complete form or their own booking (`lead-sources-report.md`).
- A booking staff opened in the panel or by the API is not the person's act: it makes no lead (`lead-touch-save-paths.md`) and it no longer stops the next form or own booking from making one.
- It is a counting rule of the Lead sources report, decided as the customer rule was (`lead-sources-customer-rule.md`).

## What went wrong?
- `pg_lead_touch_earlier()` counted every booking in a counting status, whatever its `bookings.source`. A contact with a booking staff opened then sent a form on the site: the form got `not_first`, no row was written, and the contact never showed under Leads.
- The same pattern as the paid deposit booking fixed in #16393, found by the check of that PR.

## What does the fix change?
- For the lead kind, `pg_lead_touch_earlier()` counts a booking only when its source is one of `pg_lead_touch_booking_sources()` (`site`, `link`). The statuses, the forms and the customer kind stay.
- Tests, red first: a panel booking then a form gives `mark`; a `site` booking then a form gives `not_first`; a panel booking then the person's own `site` booking gives `mark`.

## Do the contacts passed over come back?
- Not by themselves: the form that was refused is now an earlier act of its own, so no later act marks them.
- One upgrade step in the open version, safe to run twice, given out once the fix has landed. For each contact with tied visits and no lead row it finds the first own act (a complete form from the site, or a `site` or `link` booking in a counting status) and judges it as of that act's time: not a panel user, a tied visit started at or before it. The row is written with that time and the first and last visit up to it. No tied visit, no row.
- It covers the contacts the deposit booking fault passed over as well. No schema change.

## What is left open?
- A submission written by staff, an import or the API, and an order completed in the panel or by the API, may carry the same gap. The fix's PR says whether their rows can be told from the visitor's own; the rule for them is decided after that.

## Where does it stand?
- Not in the code on 2026-12-18; given out as the fix and then the repair step. The fix's PR corrects the `not_first` line of `lead-sources-report.md` and the booking line of `lead-touch-save-paths.md`, and removes this section.

Related: docs/memory/visitors/lead-sources-report.md, docs/memory/visitors/lead-touch-save-paths.md, docs/memory/visitors/lead-touch-hunt.md, docs/memory/visitors/lead-sources-customer-rule.md
