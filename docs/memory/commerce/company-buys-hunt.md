---
name: company-buys-hunt
description: Bug hunt of a business buying (2026-12-23, PR #18670): the company's name on carrier labels and panel returns, the tax boxes of the classic express order layout, what read clean, open issues
module: shipment_labels, carrier_labels, returns, vat_checkout
---

## How does a carrier label name a company?
- `pg_shipment_label_shipment()` gives the recipient `name` (the person) and `company` (`ship_tos.company`). A company with nobody named is the `name`, and `company` is ''.
- Sendcloud takes it as `company_name` (75 characters). Geliver and Kargonomi have one name field: `pg_label_recipient_name()` writes "Person - Company", the person first so that a cut keeps the person.
- Kargonomi's name check (two words, five letters) still reads the person's name only.
- Symptom fixed: a parcel to an office carried only a person's name. Shippo, BasitKargo and Aras still do: #18675.

## How do the panel's returns name the customer?
- `pg_return_customer_name()`: "Mehmet Kaya · Örnek Ofis", as View Order writes it; on Returns, Record a Return and a return's own screen. The mail to the customer still greets the person.

## Where does the classic express order page ask the tax number?
- In `includes/templates/express_order.php`, after Email. `pg_vat_tax_boxes_prepare()` runs just before the boxes: widths, and a signed-in customer's own number and office. A guest and staff seeing the page as a customer get empty boxes.
- Symptom fixed: that layout asked Company but no tax number, though `express_order.php` stores one, so the ERP account and the invoice had none.
- An own (modified) layout file is not touched. The system layout in `get_express_order.php` has no tax boxes and cuts the company at 30 characters: #18676.

## What else was found and left?
- #18673: a part payment is not shown on View Order or My Account, and Payment Received ignores it.
- #18674: an ERP account opened from a contact loses address line 2.
- #18677: the cart quotes list names the person only.

## What read clean?
- Order 1001 on a sandbox, 100 pieces, billing and delivery apart: receipt page, View Order, the ERP account made from the contact (company title, tax number, office), invoice screen and PDF, 30-day term, account statement, My Account at 390 px, order again, a minimum quantity of 12.
- Read in the code: legal documents (company in brackets), order print, Paraşüt contact, ShipWorks, the accountant's workbook.
- There is no "sold in twelves" setting (only `minimum_quantity`) and no payment notice form for the customer.

Tests: `tests/company_buys_test.php`.
