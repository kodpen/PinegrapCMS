---
name: order-returns-set-kept-paid-units
description: How many units of a kept part a later return's refund paid for (order_return_item_parts.refunded_quantity): written, cleared, read; what View Return says of a unit that came unpaid
module: returns_kept_later
---

## Which units does the refund of a later return count?
- Those it paid for, whatever "Goods in Stock" says of their arrival afterwards. Counted by arrival, a unit refunded and then said not to have arrived was paid for a second time when it came in another return: 59.54 for a set of 47.99 (#23903, PR #23924).
- How many units can still come back is another question and follows the arrival alone (`open` of `pg_return_later_states()`).

## Where is the figure kept?
- `order_return_item_parts.refunded_quantity`, on the rows of a later return. NULL: a set's first return, a return not refunded, or one refunded before the column. The table's creating step 11.0.414 brings it; 11.0.468 adds it where that step had run without it. No row is filled. Owner (2026-12-31): the column is added ("Eklensin").
- Known limit: a later return refunded before the update and then said to miss a unit is read by what arrived, so that unit is suggested again. No published version had later returns.

## When is it written?
- `pg_return_later_paid_keep()`, in `pg_return_refund()` under the order's return lock, which "Goods in Stock" takes too: the units said to have arrived by then. The sum staff type does not change it.
- Cleared when the refund does not go out (`pg_return_later_paid_clear()`); kept while the payment service's answer is unclear.
- A return whose cancelled exchange order had taken all its worth got no money yet: it is read by what arrived, and counted anew with its refund.

## Who reads it?
- `paid` of `pg_return_later_states()`: `pg_return_later_worth()`, and through it the suggestion, the return invoice's units and amount, points, the tax report, exchanges. The stock and `open` read `units`, those that arrived.

## What of a unit refunded as missing that turns out to be here?
- No return can name it again, so none can give its share. View Return says which units and how much (`pg_return_later_unpaid_text()`), above "Goods in Stock", and links the order. Where a payment service took the money it names the order's Refund button. A cash or bank order has none, and with the ERP on that window (the till's too, [[counter-sale-refund-by-lines]]) takes whole lines and no typed sum: there it says to give the money another way.
- It stays after the order's own refund, which is tied to no return; hence "if the buyer has not had it yet". Gone once no money is left on the order.
- A unit another refund paid for though it never arrived makes up for one (`pg_return_later_unpaid()`).

Tests: `tests/returns_kept_later_test.php`.

Related: [[order-returns-set-kept-part-later]], [[order-returns-set-kept-amount]], [[order-returns-in-parts-hunt]]
