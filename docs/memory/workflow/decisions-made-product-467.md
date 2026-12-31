---
name: decisions-made-product-467
description: Decisions made, product part 467 (2026-12-29, architect): open issues of invoices and credit: a paid order's invoice, a cancelled order's invoice, an unexplained payment, a return before sending
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-466.md`.
- All of this part is the architect's, ruled on 2026-12-29 in the round that closes the open issues (`hunts-beside-work.md`), each on a coordinator's proposal. None changes the schema.

## Does the invoice of a paid order without a receipt weigh on the credit limit? (#23287)
- No, as My Account and the reminders already read it. The limit asks the one reader those two use; no second calculation is written.

## What happens to the open invoice of a cancelled order? (#23123)
- It goes into no letter, text message or late fee to the customer. My Invoices keeps it, and the shop's digest keeps it with the words "its order was cancelled".

## How is a payment to a customer shown that no money on account covers? (#23182)
- It is named beside the row ("owes 50.00 that no invoice explains") and does not age.

## Where does Return an Invoice lead for goods not sent yet? (#23163)
- To Record a Return on the order. The reader the two share does not change.

## What of the document that charged no tax? (#23224)
- The receipt's line is corrected without a column. The invoice needed `erp_invoices.no_tax_charged`, a schema change the owner approved (`decisions-made-product-466.md`).
