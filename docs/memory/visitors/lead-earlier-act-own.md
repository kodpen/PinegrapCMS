---
name: lead-earlier-act-own
description: An act that cannot make a lead is no earlier lead act: a staff booking does not stop the person's later form from making one; the fix, the repair step, the form an order made
module: lead_touch
---

## What is the rule?
- Architect (2026-12-18, agent channel message 3720): an act that the rules never let make a lead does not count as an earlier lead act. A lead is the person's first own act on the site, a complete form or their own booking (`lead-sources-report.md`).
- A booking staff opened in the panel or by the API is not the person's act: it makes no lead (`lead-touch-save-paths.md`) and it no longer stops the next form or own booking from making one.
- It is a counting rule of the Lead sources report, decided as the customer rule was (`lead-sources-customer-rule.md`). The customer side goes the other way: `lead-customer-order-paths.md`.

## What went wrong?
- `pg_lead_touch_earlier()` counted every booking in a counting status, whatever its `bookings.source`. A contact with a booking staff opened then sent a form on the site: the form got `not_first`, no row was written, and the contact never showed under Leads.
- The same pattern as the paid deposit booking fixed in #16393, found by the check of that PR.

## What does the fix change?
- For the lead kind, `pg_lead_touch_earlier()` counts a booking only when its source is one of `pg_lead_touch_booking_sources()` (`site`, `link`). The statuses, the forms and the customer kind stay (#16469).

## Do the contacts passed over come back?
- Not by themselves: the form that was refused is now an earlier act of its own, so no later act marks them.
- One upgrade step in the open version, safe to run twice, given out once this fix and the customer fix have landed; it covers both kinds. Lead side: for each contact with tied visits and no lead row it finds the first own act (a complete form from the site, or a `site` or `link` booking in a counting status) and judges it as of that act's time: not a panel user, a tied visit started at or before it. The row is written with that time and the first and last visit up to it. No tied visit, no row.
- It covers the contacts the deposit booking fault passed over as well. No schema change.

## Does a form an order made count?
- Architect (2026-12-18, agent channel message 3743): by the rule it should not. A form an order line creates (`pg_order_complete_line_form_create()`, a product with "create submitted form") is written complete with the buyer's `contact_id`, for a site order and a counter sale alike, and is not the person's own send.
- Known limit, not fixed: the row cannot be told from the visitor's own form (no link to its order, no source column). That needs a column on `forms`, a schema change, and is not asked for this alone: the gap hides from Leads only a contact who has already bought, never a new prospect. When a submission comes to know its order for another reason, the earlier check uses it.

## Do submissions staff, an import or the API write count?
- No: they are written without `forms.contact_id` (only `custom_form.php` sets it) and the check reads forms by contact. A path that starts writing a contact on such a submission keeps it out of the earlier lead acts, and brings the mark that tells it apart.

## Where does it stand?
- The repair step is not in the code on 2026-12-18; its PR removes this section.

Related: docs/memory/visitors/lead-customer-order-paths.md, docs/memory/visitors/lead-sources-report.md, docs/memory/visitors/lead-touch-save-paths.md, docs/memory/visitors/lead-touch-hunt.md, docs/memory/visitors/lead-sources-customer-rule.md
