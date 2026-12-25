---
name: decisions-made-product-344
description: Decisions made, product part 344 (2026-12-25, architect): a form's fee at a later finish, form.submitted for a record an order makes, a cancelled ticket's record, a cashier without the cash right
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-343.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## Is a form's fee asked when its sender finishes it after Save for Later? (architect, 2026-12-25, #20327)
- Yes. The sender's finish works the fee out again from the answers as they stand, at the price and by the currency rule of that day, by the function Submit uses, writes the fee order and leads to the form's payment screen. The e-mails, the group and the membership wait for the payment as after Submit. One order a record.
- Staff who complete a record charge nothing, and it shows as Unpaid. Save for Later stays on a form with a fee.
- "Runs as in one go" (part 340) includes the access to a private folder and an offer's key code, once, under the same quiz rule, after the payment where one go waits for it.
- Records finished this way before the fix cannot be told from records that never owed a fee (`forms` keeps no trace of a later finish): they get no payment value, nobody is charged or mailed.

## Does a form record that an order makes announce form.submitted? (architect, 2026-12-25)
- Yes, once, when the order completes; a line completed again by a payment service's second message announces nothing. Why: a campaign profile starts for these records, so the flow it becomes must hear them.
- The payload carries `order_id`, the order line's id and where the record came from, so a flow or a webhook can leave them out by a condition. A flow or webhook already set on such a form begins to hear these records.

## What becomes of an attendee's record when the order is cancelled or the ticket given back? (architect, 2026-12-25)
- Nothing is written on the record; Incomplete would open it to its sender again. The state is read from the order line (`forms.made_by_order_item_id`), so only for records that carry the link.
- Submitted Forms shows a badge ("Order cancelled", "Ticket given back", "Partly given back") and a filter. The Summary, the exports and a designed list leave such records out unless a switch includes them; the API carries the state as a field and takes it as a filter, all by default.

## What does a cashier without the ERP cash right choose at the counter? (architect, 2026-12-25, #20359)
- "Paid now" (chosen at the start) or "Collect later"; no till, no split, no right added. The same for a shop with no till set up. "Collect later" is weighed against the credit limit and holds back paid access as for every cashier.
- With the ERP on, every counter sale paid now in full stamps `orders.paid_at` when it completes, whether its receipt is written or not; `later` and a split stamp nothing. Why: a buyer who paid cash was reminded and charged a late fee while the invoice waited for the manager.
- The reminders, the late fee, My Invoices, the digest, the Workspace follow-up and the flow event skip such an invoice by `erp_overdue_unpaid_documents()`. Invoices gets the filter "Counter payments to record": counter sale, `paid_at` set, invoice still open.
- With the ERP off nothing is stamped: the accounting sync reads `paid_at` to choose what it sends. Earlier sales stay as they are.
