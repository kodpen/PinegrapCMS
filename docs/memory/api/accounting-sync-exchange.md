---
name: accounting-sync-exchange
description: What a return paid of an exchange order in Xero and QuickBooks with the ERP off: one refund from the exchange order's row, its tax, the clearing account, a cancelled exchange, a retry
module: accounting_sync_exchange
---

## Which record is sent for exchanged goods?
- Architect (2026-12-27): with the ERP module off, a paid exchange order sends its sale and payment for its whole total, and ONE refund for what the return paid of it (`orders.return_paid`). Before it the books showed the returned goods as sold twice, their tax as owed, and the clearing account held money that never came.
- Its row is (`refund`, `orders`, the exchange order's id), written with the sale by `pg_accounting_sync_order_paid()`. No `order_refunds` row, no schema. With the ERP on nothing of this runs: the return invoice goes.
- Xero: a credit note and its payout; QuickBooks: a RefundReceipt. It comes out of the account the exchange order's sale went into (bank for `Offline Payment`, else clearing), so that account ends with the money really taken. It waits until that sale is sent.

## Which tax does it carry?
- The returned lines' own, at the first order's rates, never the exchange order's. `pg_accounting_sync_exchange_walk()` goes through the credits of a return oldest first (exchange orders, their cancellations, `order_refunds` rows whose notes name the return); each takes its share, the last the remainder, so the parts add up to the lines' total and tax. A refund of money beside an exchange uses the same walk (`pg_accounting_sync_refund_shares()`).
- Architect (2027-01-01): a refund that names its lines, a return's or a refund by lines, carries those lines' own rates and tax too, as the Tax Report reads them. One that names no lines is shared over the whole order's rates: nobody said which goods came back (#24042).
- A kept part of a returned set that comes back later stands on a line of quantity 0: its worth (`pg_return_later_amounts()`) counts at its own line's rate, its tax counted down from the line's end, so set and parts make the line's tax (#23720). Without that its money was shared over the whole order's rates.
- The rates of the first order are asked for on the Connections page while the row waits.

## What happens when the exchange order is cancelled or restored?
- `pg_accounting_sync_exchange_changed()` puts the row back in the queue. The refund of the goods is taken back (Xero: payment deleted, credit note voided; QuickBooks: RefundReceipt deleted) and one of the same amount gives the exchange order's sale back at that order's own rates. The money of the difference goes back by its `order_refunds` rows. The return can then be refunded or exchanged again without being credited twice.
- What was given back by hand before the cancellation beyond the money paid stays the return's (`pg_order_return_paid_now()`).
- A restore turns it round. The sale itself is never voided.

## What keeps it from being sent twice?
- `sync_token` holds the state of the record in `remote_id`: `s|` or `c|`, then the payout's PaymentID, or `voided`. The state is saved before the call, so a lost answer is asked for again with the same key before anything else is made.
- The key is `create`, then `create-<the record it replaces>`: a service answers a repeated key with the first record, even a deleted one.

## Which exchanges send nothing?
- One the return paid nothing of; one made or paid before the connection, or before this was added: no row, and a later cancellation adds none.
- A first order from before the connection: the exchange order's sale and refund go all the same, so the account is right; money given back for the first order is refused as "the order was not sent", as before.

## What was not tried?
- No live company: only the stand-ins (`tests/accounting_sync_exchange_test.php`, `tests/helpers/books_stand_in.php`). Deleting a RefundReceipt rests on QuickBooks' documented delete operation.
