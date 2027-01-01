---
name: order-invoice-print
description: The buyer's printed order summary (order_invoice_print.php): who may print it, one answer for a guessed id, totals rows, lines charged later apart, address lines, browser print
module: order_view
---

## How is the printed order summary served? (`__order_invoice_pdf_url`, flag `can_print_invoice`)
- Flag is true only for a logged-in owner; hidden for guest orders. Endpoint `order_invoice_print.php`: GET-only (no state change, no CSRF token), `order_id` required.
- Ownership: `orders.user_id === USER_ID` or admin (`USER_ROLE === 0`), checked before the parcels and lines are read. Another customer's order answers "Order not found." (404) like a missing one; before #11434 it answered "You are not allowed to view this invoice." and ids could be probed. Page auto-calls `window.print()`. Its name, state and seller address: `order-summary-sheet.md`.
- Totals rows: `pg_order_print_totals()`, gift card and instalment charge included (#7203: they did not add up). Below the total, once money or goods went back: "Total Refunded", "Credited on return invoices", "Net Total", and the refund's words under the status, as on My Account's order page (`pg_order_print_refund()`, PR #23985).
- Lines: `pg_order_print_lines()` (pure) splits them with `pg_order_line_charged_today()` on the order date. Whether a line recurs is read from the line sold, not the product (`pg_order_line_recurring_sql()`). The table above the totals holds the charged lines, whose totals make up `orders.subtotal`; recurring lines starting later go under Recurring Payments with their start date (#11434: they were in the one table and the lines came to more than the subtotal).
- Addresses: `pg_address_lines()` (`address-in-country-order.md`), so a province equal to the city prints once and the recipient's district stands before the city (#11434).
- Several recipients: `pg_order_print_addresses()` (`includes/fn/shipping.php`, pure) prints every complete one as "Shipping Address N" with its own tracking numbers, and each line names its address. With one, the heading has no number and the parcels stand below the totals. Before, only the first address was printed and all the numbers stood together (#18493).
- It opens in the visitor's language (`pg_tr_visitor_scripts()`) and names a product by its translation.
- Under 600 px the sheet's margins shrink, the item column keeps 6rem and the Product ID 3.5rem, breaking inside a long code: the item was three letters wide, and longer headings (German) pushed the Total column off the card (#18483).
- Amounts: the currency the order is kept in, never the picked one (`order-currency-screens.md`).
- No dependency: HTML print-CSS is a deliberate choice for this endpoint and the signature receipt; the customer prints from the browser. `order_invoice_print.php` and the signature receipt do NOT use dompdf.
- The ERP invoice is the exception (2026-09-17): it needs server-side PDF (attached to email, archived, base for e-archive rendering) with an admin-editable template, so `includes/dompdf/` is embedded (docs/memory/erp/erp-invoice-document-pdf.md).

Tests: `tests/order_invoice_print_totals_test.php`, `order_invoice_print_documents_test.php`, `order_invoice_print_lang_test.php`, `order_print_addresses_test.php`.

Related: docs/memory/commerce/order-summary-sheet.md, docs/memory/commerce/order-view-timeline-invoice-card.md, docs/memory/erp/erp-invoice-document-pdf.md
