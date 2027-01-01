---
name: order-other-person-no-card-number
description: An order that names another person than its contact card, without a company, goes by no tax number: where the rule stands, what stays, a card renamed later (#24009)
module: order_tax_number
---

## Which order, and why?
- The decision is in `order-own-tax-number.md` (owner, 2027-01-01, poll 697). Before, Jane Doe's order carried the tax number of the signed-in John Smith on every paper.
- The names are compared by `pg_order_billing_from_contact()`, the rule of `order-preview-asks-billing-rule.md`: letter case and spare spaces are no difference, nor is a card or an order that names nobody. `pg_order_tax_names_other()` only asks it.

## Where does the rule stand?
- In `pg_order_tax_of()`, which `pg_order_tax()`, `pg_order_tax_joined()` (many orders, no query a row), View Order and the checkout's boxes use. `pg_order_tax_pair()` knows no names: a new reader of an order never calls it with a card.
- A billing page whose box was emptied for another person does not fill it with the card's number again.

## What stays?
- A number typed at the checkout or written by staff, whatever the names say; what stands on an order placed before. The card's number left standing in a billing page's box under another name was sent by the buyer, so it counts as typed.
- The ERP account such an order opens is the customer's own, with the card's name and number. Its automatic invoice waits for the staff, also with "Only for buyers with a tax number" on (#24028).
- A known limit: "Issue the Invoice" pressed by hand still writes the document to that account, the card's owner, with their number. The documents card shows the name on the order and the account it goes to.
- A renewal copies the first order's empty number with the name, so it goes by none too, and the VAT check of a reverse charge does not ask about the card's id (`subscriptions-renewal-other-person.md`).

## What when the card is renamed later?
- An order without a number is compared with today's card, as it follows today's card for the number: a renamed card can take the number away from it, or give it. An order that keeps a number does not change.

## What does the store see?
- View Order says in the row of the tax number why the card's is not taken, with "Add a tax number" beside it; the correction's screen and message say that an empty box means none (`order-tax-number-correction.md`).

Tests: `tests/order_tax_number_test.php`, `tests/order_tax_number_readers_test.php`.

Related: docs/memory/commerce/order-own-tax-number.md, docs/memory/commerce/order-tax-number-correction.md
