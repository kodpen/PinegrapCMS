---
name: erp-order-other-person
description: An order that names another person than its customer's card, without a company: the automatic invoice waits, the documents card says why and shows both names, bell and log no name (#24009, #24028)
module: order_billing
---

## Which order waits?
- One whose billing name is another person's than the contact card's, with no company on the order, while the invoice would go to the customer's own account, there already or opened by the invoice itself. Before, the order of Jane Doe was invoiced by itself to John Smith's firm (#24009).
- Architect (2027-01-01): it waits, on the ground of the owner's decision of 2026-10-23 (warn and hold, #1307, `erp-order-tax-number-difference.md`): no invoice goes out by itself to somebody other than the order says.
- An order bound to another account (`orders.erp_account_id`) does not wait; one bound to the customer's own account ("Put it on my account") does. An order whose account cannot be told is refused for that, as before; one older than the contact its number stands for now (`core/contact-number-since.md`) is not compared with today's card.
- The names are compared by `pg_order_billing_from_contact()`, the rule of `commerce/order-preview-asks-billing-rule.md`: letter case and spare spaces are no difference, nor is a card or an order that names nobody. `pg_order_tax_names_other()` (`includes/fn/order_tax_number.php`) holds a company out to it and sees whether the order takes it; the tax number of such an order asks the same function (`commerce/order-other-person-no-card-number.md`).
- Such an order carries no tax number of the card either (`commerce/order-own-tax-number.md`, #24055), so nothing differs and nothing is filtered: this reason alone holds it, for an account there already and for one still to be opened.

## What does the store see?
- `erp_auto_invoice_decision()` answers `other_person`, the last reason, after `tax_number_differs`. With "Only for buyers with a tax number" on, the order waits and is not filtered. The next trigger runs the decision again.
- The bell and the log take the sentence of the key `other_person`, which names nobody and carries no number.
- The invoice step of the documents card (`erp_order_other_person_step()`, `includes/erp/order_other_person.php`, loaded by its callers) names the person on the order and the account, or the customer whose account it would open, warns, and still offers Issue the Invoice. Beside another warning it is a line of its own.
- Manual paths (the card, `add_erp_invoice.php`, the API, waybills, the till) are not held.
- No panel screen and no API call binds a finished order to another account (read, 2027-01-01): `erp_account_id` is written at completion and by the invoice. So the card names no such road.

## What does the Workspace assistant read?
- The step's `told`, the sentence without a name (`ws_change_order_now()`), as for the tax number (`erp-order-tax-number-difference.md`).
- The card asks whether the viewer may open the contact only when somebody is signed in: `pg_can_open_contact(null, …)` calls `validate_user()`, which ends a run without a session. Before, an assistant that read an order with a tax number difference stopped there without a word (sandbox, 2027-01-01).

Tests: `tests/erp_auto_invoice_test.php`.

Related: docs/memory/erp/erp-auto-invoice.md, docs/memory/erp/erp-order-documents-flow.md
