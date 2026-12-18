---
name: lead-touch-save-paths
description: The save paths that call pg_lead_became(): form, site order, payment callback, counter sale, marketplace order, booking, deposit booking, paid invoice
module: lead_touch
---

## Where is it called?
- `custom_form.php` and `submit_order.php` right after `pg_lead_tie()`, so the visits tied back are the touches.
- An order the payment service's message completed (`pg_order_complete_from_payment()`: every PayTR order, a card callback that beat the return): there, from the visits tied before; the visitor's return that then finds the order complete ties the browser and asks again through `pg_lead_order_return()` (`already` when the callback wrote it) (#16393).
- A counter sale (Create Order and `POST /orders`): `pg_local_order_complete()` asks when the sale has a contact (a walk-in does not), after the order takes its contact and before the ERP invoice, so the row is the order's; with the ERP off too. No `pg_lead_tie()`: the browser is staff's (#16487).
- A marketplace order: `mp_order_write()` (`includes/api/outbound/orders.php`) asks for its contact with `pg_lead_became()`'s fourth argument `$at` = the order's date (`mp_order_date()`): the row's time, and only visits up to it are touches, as a first connection imports months-old orders. No `pg_lead_tie()` (#16487).
- Not asked: a subscription renewal order (`pg_order_complete()` from `subscription_renewal.php`), never the contact's first order.
- A contact with no tied visit gets no row (`no_visit`); the later site order is then `not_first`.
- A booking: `pg_booking_confirm()` with a source of `pg_lead_touch_booking_sources()` (`site`, `link`), through `pg_lead_became_booking()` (the account's `user_contact`; a guest booking has no contact). Panel and API bookings make no lead, and `pg_lead_touch_earlier()` counts no such booking as an earlier lead act, so the person's later form or own site booking still makes the lead (#16460).
- A deposit booking becomes one in `pg_booking_deposit_mark_paid()`, not `pg_booking_confirm()`, and asks the same there (#16393): before, it made no lead yet counted as an earlier booking, so no later form made one either.
- A paid invoice: `erp_invoice_refresh_paid()` (`includes/erp/settlement.php`), where `erp.invoice.paid` is announced, through `pg_lead_became_invoice()` (sales invoices only, the account's `erp_accounts.contact_id`).

Related: docs/memory/visitors/lead-sources-report.md, docs/memory/visitors/lead-touch-hunt.md
