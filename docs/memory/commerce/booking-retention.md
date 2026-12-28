---
name: booking-retention
description: How long bookings are kept (cancelled rows pruned after 400 days by the general job) and what the personal data export and erasure do with a person's bookings (#5032)
module: booking_retention
---

## How long is a booking kept?
- A `cancelled` row goes 400 days after its last change (`GREATEST(updated_at, created_at)`), decided in #5032. Every other status stays: a held, done or no-show booking is the shop's record. `pg_booking_retention_limits()`, `pg_booking_retention_cutoff()`, `pg_booking_retention_where()` are pure (`tests/booking_retention_test.php`).
- `job.php` calls `pg_booking_retention_due()` / `pg_booking_retention_run(5)` (`includes/fn/booking_retention.php`): once a day, behind `pg_booking_ready()`, `DELETE … LIMIT 1000` until a batch comes back short; state file `data/temp/booking_retention.json` written only when through. A pass that removed rows writes one Site Log line. No index on status: the table is small, a scan a day is enough; no schema change.
- A pruned booking's `<#booking:N>` Workspace tag no longer opens; its deposit order stays (the order carries nothing about the booking).

## What does the personal data export hold?
- Section `bookings` (after `stock_notify`): rows by `bookings.user_id`, `bookings.email` or, without an e-mail address, phone and name ([[booking-without-email]]), with `service_name`; `manage_token`, `slot_at`, `hold_until` left out ([[personal-data-export]] lives in `core/`). One the account made for somebody else is not in it.
- With a shared address the name on the booking goes before the account that made it (`name_first`, #23053): a parent's account books for each child, and a child's request named no lesson and left them all after the erasure.

## What does the erasure do?
- Entry `bookings` of `pg_privacy_erase_tables()` (after `stock_notify`), found by the same three, anonymised: name `{name}`, email `{token}`, phone, notes, `manage_token` emptied (the mailed link stops working), `user_id` 0. The row stays on the agenda with its service, staff, times, status and deposit.
- One the account made for somebody else stays, slot, name and link (#22902): `other_booking_ids`, entry `other_bookings`. It is another's when it carries another e-mail address and the first name differs from every contact of the person (`pg_booking_is_anothers()`); without an address of its own it goes as before. It loses `user_id` and the erased person's phone number, unless the other has it too.
- Once staff ticked who is meant, one in the name of a listed person who was not ticked stays too (`pg_privacy_people_other_names()`, #23053).
- First `_pg_privacy_erase_apply_bookings()` cancels the person's live bookings not yet begun (`pg_booking_erase_cancel_where()`: a status that `pg_booking_can_move()` lets go to cancelled, `start_at` > now, `slot_at IS NOT NULL`) as the agenda does (`status`, `slot_at = NULL` in one UPDATE), so the slot opens. No `booking.cancelled` event or mail: the person is being erased. A booking under way or past keeps its status.
- The erasure's screens list these bookings before and after (time, service, staff: `pg_privacy_erase_coming_bookings()`). The staff is told of each as of a booking the customer cancels (`pg_booking_staff_bell()`), after the name is replaced.
- A hold already cancelled when its time was given back (status `cancelled`, `hold_until` > 0: `pg_booking_deposit_lapsed()`) gets `hold_until` 0 too (`pg_booking_erase_unlapse_where()`), so a deposit paid after the erasure only records the payment. Before, it rebooked the anonymised row as confirmed, with a new manage link and the created event (bug hunt, 2026-12-09).
- A request without a slot (a late deposit that found its time taken, "Deposit awaiting refund") is not cancelled: cancelling it opened nothing and turned the badge into "Deposit paid", so the owed refund vanished from the agenda; refunds go through the PSP reference after an erasure (#1706).
- Booking audit lines carry no personal field (`pg_booking_agenda_audit_fields()`), so the audit field list needs no booking entry.
