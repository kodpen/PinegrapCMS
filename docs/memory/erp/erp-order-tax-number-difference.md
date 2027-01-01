---
name: erp-order-tax-number-difference
description: The order's tax number not on its ERP account: automatic invoice held, documents card shows both numbers, bell and log neither (owner decision 2026-10-23, #1307)
---

## Where does the difference come from?
- The order goes by its own tax number, else the contact card's (`erp_sale_tax_number()`, `commerce/order-own-tax-number.md`). Its invoice goes to `orders.erp_account_id`, else the contact's account (`erp_order_invoice_account_id()`, the writer's rule), which `erp_account_for_contact()` returns untouched; the invoice copies that account's `tax_number` and the e-document provider gets that copy.
- The buyer types another number at a later checkout, after the account exists; or an order without its own number follows a card that changed (commerce/checkout-contact-card-update.md).
- A cancelled invoice clears `orders.erp_invoice_id`, not `erp_account_id`, so the next invoice goes to the cancelled one's account. On dev, orders 1172-1174 bill accounts 7/8 (3130557669, no contact) while contact 140 says 1234567808.

## When do the two numbers differ?
- `erp_tax_numbers_differ()`: compared as `erp_edoc_account_norm('tax_number')` keys (letters and digits only, upper case, 11111111111 as none). An order that goes by no number: no difference. An account with none under a numbered order differs. A prefix on one side (TR…) or a lost leading zero differs.
- An order with no account yet has nothing to differ from: its first invoice opens the account with the order's number.
- A later checkout that rewrites the card leaves an older order alone: it keeps its own number (#20880).

## What does the store do? (owner decision 2026-10-23: warn and hold, #1307)
- The automatic invoice is not issued: `erp_auto_invoice_decision()` answers `tax_number_differs`, after `unpaid`; `erp_auto_invoice_for_order()` logs it and rings the bell with `erp_auto_invoice_tax_number_reason()`, which names neither number (the log is never deleted, the bell is pushed to phones, a TCKN is a person's ID). With "Only for buyers with a tax number" on, such an order is held, not filtered as `no_tax_number`. Nothing marks the order as held: fixing a number issues nothing, but the next trigger (with order_shipped, every further shipment or new tracking number) runs the decision again and issues it once the numbers agree; otherwise the card's button does.
- The documents card's invoice step (`erp_order_flow_state()`) names both numbers and the account (`erp_order_tax_number_difference_text()`), warns, and still offers Issue the Invoice: the operator corrects the order's number (`commerce/order-tax-number-correction.md`), the account, or the card where the number is the card's, or issues to the account as it is. The text says whether the order or the card names the number.
- An account the order is billed to (not the contact's own) may rightly differ, and the text says so; Edit Contact is offered only for the contact's own account and the card's number, Edit the account always. With the automatic invoice on, the text adds that the store does not issue it on its own while they differ. Blocked for another reason, the step shows the difference as a line of its own.
- Architect (2027-01-01): what a Workspace assistant reads of the warning says that there is a difference and where to look, with no number and no title (`told`, `erp_order_step_warned()`). The value of a record behind another right does not go into an answer others read, even where reading is allowed.
- Manual paths (the card, `add_erp_invoice.php`, the API, waybills, the till) are not held.

## Which tests cover it?
- `tests/erp_auto_invoice_test.php`: the comparison, the decision's new reason and its place, the texts (no number in the bell's), the card's warning.
