---
name: lead-touch-repair-step
description: Upgrade step 11.0.336 writes the lead and customer rows of the contacts passed over before #16460 and #16487: which act, its moment, the indexed reads, the walk and its pauses, safe to run twice
module: lead_touch
---

## What does it repair?
- Contacts with a tied visit and no lead row or no customer row (`contact_journey` kind 3 or 4) that the old first-act rules skipped: a form refused because a staff booking or an unpaid deposit booking counted as earlier (#16460, #16393), a customer whose first order was a counter sale or a marketplace order, which never asked (#16487). Fixes #16461.
- The live paths do not correct them: the refused form is now itself an earlier act, and the customer's later site order is `not_first`.

## Which act and which moment?
- `pg_lead_repair_act()` reads one record (pure). Lead: a complete form at `submitted_timestamp`; a booking in `pg_lead_touch_booking_statuses()` with a source in `pg_lead_touch_booking_sources()` at `created_at`, a deposit booking at `paid_at`. Customer: a `complete` or `exported` order of any type at `order_date`; a paid sales invoice at its last `erp_settlements.created_at` (its `updated_at` when none).
- `pg_lead_repair_first()` takes the earliest per kind; at the same second a form before a booking, an order before an invoice, then the lower id.
- `pg_lead_repair_contact()` hands it to `pg_lead_became()` with `$at` = that moment and `$first = true`, which skips the earlier-act read (it counts later acts too). The rest is the live verdict: not a panel user (as of today: `pg_lead_journey_contact_is_staff()`), not already marked, a tied visit started at or before the moment; touches are the first and last visit up to it. No visit by then: no row.

## How is it safe on a large site?
- Wanted contacts in batches of 1000 by contact id: `lead_visits` (`idx_contact_started`), then `contact_journey` (`idx_contact_at`).
- `forms` and `orders` have no index on `contact_id`; adding one is a schema change, not made. Each table is read once a pass by primary key in windows of 20,000 ids (`pg_lead_repair_slice()`), keeping each wanted contact's first form or order.
- Bookings and invoices per batch of 200 contacts by index (`pg_lead_repair_rows()`): `user.user_contact`, `bookings.idx_user`, `erp_accounts.idx_contact`, `erp_invoices.idx_account`, `erp_settlements.idx_invoice`.
- The contacts are judged in id order. Past the 30 s budget it pauses (`install_pause()`) after a batch; the `config_text` row `lead_repair` holds the last contact and the rows written, then `done` (`release/long-steps-place-in-database.md`). A contact another request held (`busy`) leaves no `done`: the next run judges again.

## Is it safe to run twice?
- Yes: a contact with the row gets `already`; a second run reads `done`, writes nothing and says every contact with a tied visit before its first act already has its row. Rows only, no schema change.
- Checked on a sandbox (2026-12-19): a form refused after a panel booking, a deposit booking, a counter sale, a marketplace order, a paid invoice, one contact without a tied visit; run 1 wrote the rows at the acts' moments, run 2 nothing, and a run paused after every window gave the same rows.

Related: docs/memory/visitors/lead-earlier-act-own.md, docs/memory/visitors/lead-customer-order-paths.md, docs/memory/visitors/lead-touch-save-paths.md
