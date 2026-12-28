---
name: booking-cancel-deposit-order
description: The unpaid deposit order of a cancelled booking (#22845): cancelled with it when the deposit is all it holds, "Also cancel the unpaid order" in Edit Booking, which orders stay and what the lists say
module: booking_deposit_back
---

## What happens to a booking's unpaid deposit order when the booking is cancelled?
- Architect (2026-12-28, #22845): it is cancelled together with the booking when the deposit is all it holds, by the one function of any order cancel. The mirror of "Also cancel the booking" ([[booking-deposit-given-back]]).
- An order with other goods, with an invoice or with any money on it stays, and the order lists say that its booking is cancelled. A paid deposit stays as decided before.

Related: docs/memory/commerce/booking-deposit-given-back.md, docs/memory/commerce/booking-deposits.md
