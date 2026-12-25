---
name: erp-line-unit-shown
description: The unit's name beside every quantity of an ERP document line, on screens, papers and the customer's quote page: one rule, its language, long names, a shop's own template, what prints none (#19488)
---

## Where is a line's unit printed?
- Beside the quantity wherever a document's line is read: "1.62 kilogram". Panel screens (the received e-invoice too) and the quote page a customer opens (`erp_quote.php`) through `erp_quantity_unit_html()` (`includes/erp/money.php`).
- The papers through `unit_name` of the template's `lines`: `invoice_default.html` draws the invoice, the return, the proforma, the quote and the customer's copies in My Account; `purchase_order.html` the purchase order. The delivery note has a column for it.
- Before, the invoice screen, its PDF and the quote page printed "1.62" alone (#19488).

## Is the plain piece printed too?
- Yes, "2 piece", everywhere alike: a document with kilos and pieces on it says of each line what it counts. A line without a unit prints the figure alone.

## In which language, and which name?
- `erp_waybill_unit_label()`: the name in the language the document is written in (`erp-address-country-language.md`). The list holds the cubic metre (MTQ) and the tonne (TNE) since #20440, the kilowatt hour (KWH) since #20492. A new code also gets its name in `erp_edoc_isbasi_unit_name()`, which sends one it does not know as a piece. A code outside the list (up to 10 characters, typed or from a supplier's e-document) prints as it is stored.

## What does a long name do?
- It moves under its figure whole: `.lines .unit` in the templates sets `white-space: normal` and `overflow-wrap: normal`, since the cell itself is `nowrap` and breaks a word anywhere ("metrekar-e"). On the invoice screen the cell has no `text-nowrap`: with it the lines table scrolled sideways at 1,440 px.

## What prints none?
- An order's own papers and the cart: a product carries no unit, and the store sells whole ones (`commerce/sale-by-weight-hunt.md`).
- A shop's own saved invoice template stays as it was written: its owner adds `{{unit_name}}` after `{{quantity}}` (the placeholder list of the ERP settings names it), or goes back to the built-in template. The kept PDF of an issued invoice stays as issued.
- Reports by product (profit, stock) add up lines of any unit and name none. No document adds quantities up.

Test: `tests/erp_line_unit_shown_test.php`.

Related: docs/memory/erp/erp-line-product-code.md, docs/memory/erp/erp-line-quantity-places.md, docs/memory/erp/erp-document-template-css.md
