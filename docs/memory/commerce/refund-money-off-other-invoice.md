---
name: refund-money-off-other-invoice
description: "A confirmed refund takes its money off the other ERP invoice it paid: what is lowered, a closed period, the note on the invoice and the account, the order's step, the API field (#19909)"
module: refund_money_elsewhere
---

## What happens to the other invoice when a refund is confirmed?
- Architect (2026-12-24): the second yes takes the money off it as well, the choice already set: "Take 40.00 USD off INV-7". The invoice asks for the 40.00 again; before, it stayed Paid with money that had left the shop.
- Only the part of the refund that stands there is taken, the newest allocation first, in the receipt's currency. Each invoice gets one audit line; no ledger row beside the exchange difference.
- Switch off: the refund goes through, the invoice stays Paid and carries the note below.
- Code: `includes/erp/refund_elsewhere.php` reads and writes, `includes/fn/refund_money_elsewhere.php` asks. An allocation is lowered by `erp_allocation_lower()`, the one "Free … from this invoice" uses.

## In one transaction with the refund?
- Record a Payment opened from the order: yes, payment and allocation together (`erp_refund_elsewhere_pay()`).
- The other doors give the money back outside the ERP first; the invoice follows at once in its own transaction. If that fails the refund stands, the reason is logged and the note stays.

## Who may take it off?
- The cash right of an allocation; over the API the scope `erp_cash:write`. Without it no switch is shown, the refund goes through and the note stays for somebody who may.
- API: `confirm_money_elsewhere: true` frees it too; there is no way to say no. Over a sign-in on MCP the refund is closed before the field is read.

## An allocation in a closed period?
- It stays as it was filed, as "Free … from this invoice" leaves it: the refund goes through, nothing is lowered, no switch is offered and the question carries the period lock's sentence. With part of it in the open period only that part is taken off.
- The note stays with its button disabled and the same sentence; once the lock is moved it can be pressed. `pg_refund_elsewhere_open()` is the one filter, `erp_refund_elsewhere_lower()` checks again under the row locks.

## And when nobody could be asked?
- Nothing is undone. The other invoice and its account carry a note, "€40.00 on invoice INV-7 went back to the customer with the refund of order #1002", with the same button. After a customer's own cancel it says the refund is still to be made.
- A refund the payment service reports by itself shows the note once the ERP knows that the money went out: the order records the refund, or a payment out with the order's id exists. Until then the alert and the Site Log line name the invoice and say that the payment has to be recorded on the order's "Invoice and delivery documents" card. An order with an automatic receipt gets that payment by itself, before the alert is written, so its note stands at once.
- Worked out when the screen is read (`erp_refund_elsewhere_notes()`), so an old case shows it too. A note goes when the money is taken off.
- A press after the figure changed is refused with "Look at the amount again".

## What does the order's step "Refund of the money" count?
- What really went back: money that pays another invoice is not owed, unless it was refunded all the same. Then it counts as received here (`pg_refund_elsewhere_gone($order_id, true)`), so a refund of 100.00 is asked for as 100.00 and matched by a payment of 100.00.

## Why does the invoice then say the account holds that money?
- A refund that was not recorded in the ERP leaves the receipt as the account's credit; recording the payment closes it. Allocated again before that, the note comes back.

Tests: `tests/erp_refund_elsewhere_test.php`, `tests/refund_money_elsewhere_test.php`.

Related: refund-money-used-elsewhere.md, docs/memory/erp/erp-free-over-allocated.md, docs/memory/erp/erp-auto-receipt-taken-back.md
