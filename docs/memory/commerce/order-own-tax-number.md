---
name: order-own-tax-number
description: The tax number and tax office an order keeps itself (orders.tax_number, orders.tax_office): who writes them, the one reader, which order takes none, how the orders placed before were filled
module: order_tax_number
---

## Where does an order's tax number come from?
- An order keeps the number and the tax office it was placed with in `orders.tax_number` and `orders.tax_office` (#20880; owner, 2026-12-24, poll 484, `workflow/decisions-made-schema-107.md`). Before, every paper read the contact card, so a card corrected later changed old orders.
- `pg_order_tax($order, $contact_id)` (`includes/fn/order_tax_number.php`, required where it is used) is the one reader: the order's own, else the card's. `pg_order_tax_pair()` puts the two together, pure: the card's office stands beside an order's number only when the card names the same number.
- Many orders: `pg_order_tax_columns_sql()` in a query of orders joined to `contacts`, then `pg_order_tax_joined($row)` for each row; no query a row.
- `orders.vat_id` is another thing: the id VIES confirmed.

## Which order takes no number from the card?
- Owner (2027-01-01, poll 697): one that names another person than its contact card and has no company written on it goes by no number. Before, Jane Doe's order carried the tax number of the signed-in John Smith (#24009). Price accepted: a customer who writes their name otherwise gets none either; staff add it.
- The trap: every reader takes the card's number when the order has none, so leaving it out at completion alone brings it back: the rule stands in `pg_order_tax_of()`, under every reader. More: `order-other-person-no-card-number.md`.

## Who writes it?
- The three checkout handlers: `pg_order_tax_save_typed()`, whatever "Update my contact info" says. An emptied box clears it, a form without the boxes writes nothing, a new number drops the old office.
- `pg_order_tax_settle()` as the order is placed: one without its own takes the card's, but for the orders above. Called by `pg_order_complete()` (web orders, renewals, form fees, deposits) and `pg_local_order_complete()` (Create Order, `POST /orders`).
- A renewal copies its first order's, with the billing block it belongs to. A reorder copies no billing block, so its number is typed or the card's.
- A marketplace order: `mp_order_tax()` from `customer['tax_number']` and `['tax_office']`, else the card's. Trendyol's fields are in its docs (`invoiceAddress.taxNumber`, `taxOffice` on a corporate order, `identityNumber` else). n11's (`taxId`, `taxOffice`, `tcIdentityNumber`, or `billingAddress`): a third-party sample, no live order seen. eBay gives a tax id only in getOrder, not called.
- A cart opened through its link (`pg_cart_link_reset_columns()`) and an order handed to another person (`order_history_retrieve_order.php`) lose it with the billing block: every new personal column of `orders` belongs in both lists.

## How did the orders placed before get theirs?
- The columns came with 11.0.407. The step `upgrade_2026_11_0_order_tax_number_fill()` (11.0.421) copies the card's once onto every order that is no cart, 5,000 ids at a time; `config_text.order_tax_number_fill` holds the last id, then `done`, so a rerun copies nothing.
- Sandbox, 200,000 orders of which 120,000 were filled: 2.3 s on InnoDB, 1 s on MyISAM (MariaDB, 2026-12-26).

## Who reads it, and who does not yet?
- The checkout's boxes (order, then the signed-in customer's card) and the ERP: `erp_sale_tax_number()`, the account an order opens (`erp_account_data_with_order()`; where the card names another number, the name and address come from the order's billing block too), the held invoice (`erp/erp-order-tax-number-difference.md`).
- View Order's billing block, where staff correct it (`order-tax-number-correction.md`).
- The printed order, the orders export, Paraşüt, the API, webhooks and a renewal's VAT check (`order-own-tax-number-papers.md`).
- The erasure empties both columns (`pg_privacy_erase_tables()`), the export of a person's data prints them with the order's row.

## Which test covers it?
- `tests/order_tax_number_test.php`.
