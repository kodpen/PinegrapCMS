---
name: order-no-certificate-on-file
description: "No certificate on file": the mark of an order sold tax-exempt by the box with no certificate behind it, on View Orders, View Order, the order export and the API's order (certificate_on_file)
module: tax_exemption_order
---

## Which order reads "No certificate on file"?
- One sold with the tax-exempt box (`orders.tax_exempt`, no VAT id, no cart) whose contact has no certificate for the order's own day and place. An order that was not exempt, or that a reverse charge on a VAT id made untaxed, never does.
- The order keeps no certificate (`workflow/decisions-made-schema-102.md`): the contact's rows answer. A certificate added later clears the mark; one removed, or a deleted contact, brings it back.
- One certificate that holds in one of the order's places is enough, as at the checkout (`pg_tax_exemptions_reach()`). So a certificate for Texas added later also clears an order whose Californian line was sold untaxed.
- Places: the recipient's address, the billing address for a line without one, the shop's own country and state for a counter sale (the state only while Accounting is on).

## Who answers?
- `pg_order_no_certificate_sql()` (`includes/fn/tax_exemption_order.php`), the one condition for the pill, the filter, its count, the search, the export and the API; `pg_order_certificates()` reads the rows for View Order with the same `pg_order_certificate_covers_sql()`.
- That is `pg_tax_exemption_holds()` written in SQL: a change of the rule is made in both. They agreed on 160 random orders on a sandbox.
- `pg_order_no_certificate_column()` gives 1, 0, or NULL where the question does not arise; before the upgrade there is no column, no mark and `(1 = 0)`.

## Where is it shown?
- View Orders: an amber pill beside the status and the quick filter `?quick=no_certificate` with its count, drawn only while an order is on it or it is on. It narrows the exports too. The strip's count and the list's figures come from the cells of `pg_order_list_figures_sql()` (column `no_certificate`), not from `pg_order_list_quick_counts_sql()`: a new quick filter needs both. In the strip whose counts come late it is hidden until one is counted.
- View Order: the pill in the head; under "Tax-Exempt" either "No certificate on file" or "Certificate on file with the contact" with number, place and last day, worded as the contact's and not as the order's.
- Export: `certificate_on_file` (yes, no, empty) as the last column, only when the file holds an order sold exempt by the box.
- API: `certificate_on_file` true, false or null on every order of the staff API; the storefront's order does not carry it.
- Not on a contact's own order list (`view_orders_for_contact.php`).

## What does it cost?
- No query a row and none more on the list: the same count before and after, with 2 and with 160 orders. View Order 1 to 3 more, one of them the certificates, the others the names of their places.

Tests: `tests/tax_exemption_order_test.php`.

Related: docs/memory/commerce/tax-exemption-checkout.md, docs/memory/commerce/contact-tax-exemptions-table.md, docs/memory/commerce/orders-list-quick-filters.md, docs/memory/commerce/orders-export-portions.md
