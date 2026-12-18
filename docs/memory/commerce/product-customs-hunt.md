---
name: product-customs-hunt
description: Bug hunt of a product's customs data (products.hs_code, origin_country, 2026-12-18): Modify Selected, copies, import/export, Site API, label customs lines; what was fixed, read clean, left
module: product_customs
---

## What was the area?
- `includes/fn/product_customs.php` and where the two columns flow: Products › Modify Selected (`edit_products.php`, its template), Duplicate Products and `duplicate_product()`, Import Products and Export Products, the Site API products resource, the customs lines of carrier labels (`includes/fn/shipment_labels.php`, Shippo, Sendcloud). The product screen (`product_builder.php`) was left to its own hunt.
- Code and unit tests only; no screen changed.

## What did it fix?
- Export Products .xlsx: an HS code typed or edited in the workbook became a number in Excel's General column (0901.21 → 901.21, 6109.10 → 6109.1) and the import stored that wrong code. The `hs_code` column now carries the Text format (style 2, numFmt 49, also on `<col>` for empty cells); checked with LibreOffice and `pg_sheet_rows()`.
- Carrier labels: a customs line was declared with `order_items.product_name`, which checkout fills with `products.name` (Product ID / SKU), so Shippo and Sendcloud told customs "MUG-01". Now `products.short_description` (the screen's Product Name), the line copy only for a deleted product. The packing `items` keep the SKU.
- Tests: `tests/product_customs_hunt_test.php`.

## What was left?
- A CSV opened and saved in Excel still loses a leading zero or a last zero; the file cannot stop it, and the parser takes "901.21" (any digit groups). A tighter rule (first group 4 digits, 6+ digits) would change what saved values mean: needs a decision.
- A country by name ("Turkey") or "UK" is refused (row left out, named in the import result); lower case and spaces are taken. Accepting names is a behaviour choice.
- A JSON number for `hs_code` in the Site API is read as text ("6109.1"); the schema says string.
- A bundle is declared as one line with its own HS code, not its contents.

## What read clean?
- Parsers: trim, upper case, retired AN/CS, 16 characters, a space or letter inside refused; Modify Selected set/clear/refusals and the SQL; both copy paths' column order; import positions, empty cell left alone, refusal list; export heading and position.
- Site API: null and '' clear (router), 422 names the field, 503 before the step, values read before the dry run, the product object's null.
- Labels: variant rows carry their own values; no code → shop default → refusal naming the product; price `round()` in minor units, order's charged currency, `/100` to the carrier (hundredths for every currency); weightless share; return lines.
