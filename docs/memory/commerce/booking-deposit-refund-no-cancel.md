---
name: booking-deposit-refund-no-cancel
description: A booking request whose deposit awaits a refund cannot be cancelled by the customer (#16100, #16117): manage page and My bookings show a sentence instead, a posted cancel is refused
module: booking_manage
---

## Can the customer cancel a request whose deposit awaits a refund?
- No. Architect (2026-12-17, #16100): a cancel would turn the badge into "Deposit paid" and the owed refund would leave the agenda. `pg_booking_manage_rights()` gives `cancel` false and `refund` true for it (#16117), until the whole refund is on the order ([[booking-deposit-given-back]]).
- Manage page: in the Cancel button's place, "Our team will get in touch with you about your deposit." (`pg_booking_manage_refund_text()`, the pay page's closing sentence). A cancel posted anyway gets the same sentence, and `pg_booking_manage_cancel()`'s UPDATE skips a requested row with `order_id > 0 AND paid_at > 0`, but for one read with its refund recorded.
- My bookings: the link reads "Change booking" (move allowed) or "View booking", not "Change or cancel"; the sentence stands under the row (the booking lists add it to the details line).
- The move stays: it books the new time and writes `slot_at`, keeps `requested` and the paid deposit, so the refund state stays in sight until staff confirm.

## Tested?
- `tests/booking_manage_test.php`: rights for a refund-owed request, unpaid and confirmed rows unchanged, the posted cancel refused before the write and in the UPDATE. No database run.

Related: docs/memory/commerce/booking-deposit-late-payment.md, docs/memory/commerce/booking-deposits-hunt.md
