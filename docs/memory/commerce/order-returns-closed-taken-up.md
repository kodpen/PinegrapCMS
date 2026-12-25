---
name: order-returns-closed-taken-up
description: A closed return whose parcel never came: Mark the Goods Received when it arrives late, Nothing Was Sent when the customer never sent it, which pieces are free after each, and the timeline
module: returns
---

## What can be done with a return closed while its parcel was on its way?
- Its pieces stay held (`pg_return_holds_goods()`: closed with `shipped_at`), so nobody asks for them twice. Two ways lead on, both on View Return (card "The Goods") and both by staff.
- The parcel arrives: "Mark the Goods Received". The return is received again, with the same question about the stock, and the refund, the closing or the giving back follow as from any received return. No other status leads there from closed.
- The customer sent nothing (pressed "I have sent it" by mistake): "Nothing Was Sent" (`pg_return_not_sent()`). The return stays closed and its pieces can be asked for again.
- `pg_return_can_take_up()` is the one rule for both: closed, `shipped_at` set, never received, never refunded. Before (#20210, PR #20404) neither existed and the pieces were held for good.
- "Record a Return" names these returns (`pg_return_kept_hint()`), with nothing left to return and under the lines while one is held. API: `action` `receive` and `not_sent`; assistant: `status` `received` and `not_sent`.

## How is it kept, without a column?
- "Nothing Was Sent" sets `shipped_at` back to 0, the stamp every reader of the held pieces already asks. The late arrival sets `closed_at` back to 0: the return is open.
- Who said it and when is a line of the audit trail (`parcel`: `sent` to `not_sent`, `status`: `closed` to `received`); View Return's timeline reads them from there (`pg_return_timeline_of()`), with the closing the late parcel undid. Lines the audit trail no longer keeps are not shown.

## What if the parcel comes after "Nothing Was Sent"?
- That return stays closed: its pieces are free and may stand in a newer return, and two returns never hold one piece. Record a Return for them, or mark the newer return received.
- Both moves are made under the order's return lock, the one a new return is saved under, and the row is read again there: of two people the second is refused.

## What is told, and what follows?
- No e-mail on either move. The late arrival announces `order.return.received`; "Nothing Was Sent" announces nothing.
- The refund falls due 14 days after `shipped_at` as for any return, so a late parcel's day may be past: My Account shows it, and a reminder that rang before the closing does not ring again.
- `shipped_at` at 0 takes the return out of the product card's Returns; the sales watch counts requests by their day and still counts it, as it does a withdrawn one.

Tests: `tests/returns_taken_up_test.php`.

Related: docs/memory/commerce/order-returns.md, docs/memory/commerce/order-returns-after-a-repair.md, docs/memory/commerce/order-returns-stale-moves.md
