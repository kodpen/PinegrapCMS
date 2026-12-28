---
name: tailor-alterations-hunt
description: Bug hunt of a tailor and alterations shop (2026-12-28), from the measuring form to the collected suit and the month's books
---

## Which story is walked?
- A suit ordered with a measuring form and a deposit, fittings booked against it, several garments ready one after the other, alterations at the counter, a groom's party of six paid by one person, cloth by the metre, a garment never collected, the month in the ERP. Sandbox with the ERP, made-up data (#23104).

## What was fixed?
- A counter sale with a hem left out: its invoice was settled by the rest and the return's credit, yet View Order, the list and the paper went on saying "Partially paid". What was credited now counts (`counter-sale-order-screen.md`).
- A suit cancelled for dearer cloth, its $300.00 deposit put on the new sale's invoice: the cancelled order asked to give $963.43 back, its whole total. It now owes nothing and says so (`order-cancel-deposit-owed.md`).

## What reads clean?
- The order: measures corrected after it, a shirt left out after the deposit, then Payment Received; trousers alone on a delivery note.
- Fittings: booked, moved, missed, one after the promised day, a customer with a phone number alone.
- The party: six counter sales paid by one receipt; one suit given back and paid back.
- A garment never collected: cancelled, returned, refunded.
- Cloth in metres: the warning about whole units, 3 m used up in the work.
- The month: aging, VAT, cash flow and dashboard give the same figures. The dearer cloth's new invoice names the free $300.00 of the cancelled order.

## What was left?
- A cancelled order whose invoice nobody cancelled is still on the overdue list, and its customer would be reminded to pay: needs a decision, #23123.
- `pg_return_payment_state()` and `erp_auto_receipt_waits_again()` compare a counter sale's receipts with its whole total too; read only, no fault shown.
- A receipt's proposed allocation starts at the oldest invoice, not at the order the deposit was meant for; it is changed by hand.

## Which limits are no fault?
- Staff change no line of a placed order; there is no "ready for pickup" state; a return takes whole units and `order_items.quantity` is an integer (#19491).
- The "Awaiting payment" tab leaves counter sales out; a receipt for a "Collect later" sale does not stamp `paid_at`.
