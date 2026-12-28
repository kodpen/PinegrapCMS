---
name: page-trouble-field-names
description: "Form left" names a field by its label where the beacon sent the number of its form_fields row (system layouts draw no label): which names are read, the page's own rows only, joined rows, what stays
module: page_trouble
---

## Why does a row hold a number in place of a label?
- (#22362) A form's system layout (`get_form_info()`) writes the label into a table cell of its own, with no `<label>`, `aria-label` or placeholder, so the page's script falls back to the field's `name`. The Visitors overview showed "440" where the visitor saw "Konu".
- The names sent: `440` on a Custom Form, `field_12` on Billing Information, Shipping Address & Arrival and Express Order's billing form, `shipping_3_field_12` on Express Order's shipping form; `[]` at the end when several values may be picked.

## What does the script take the name from?
- The field's label (one holding a list or a text area is passed over), else `aria-label`, placeholder, name; read at the first thing typed, before a label can repeat it (a slider's figure, a picked file).
- A radio button or one of several check boxes: its label is the answer, so never that; the legend of a fieldset with this question alone, else the group's name, else the field's name or number (`question()`).

## Where is it named?
- Where the rows are read, `pg_page_trouble_page()`, so rows counted earlier are named too and the Visitors section, the Studio's layer and `GET /reports/page-clicks` show the same. The table keeps what was sent.
- `pg_page_trouble_field_id()` reads the number, `pg_page_trouble_field_labels()` asks `form_fields` once for all rows of the page, with the page's id in the condition: a deleted field or another page's number stays as it was sent and tells nothing of that page.
- The label's text is `ws_change_answer_label()` (no markup, no closing colon, 60 characters); a field with an empty label shows its `form_fields.name`.

## What of one field under its label and its number?
- `pg_page_trouble_name_fields()` joins forms left of the same page part, form address and label (a closing `:` or `*` aside) into one row with their sum: a page whose layout changed holds both. Two fields with the same label on one form are one row, as they are where the label itself is sent.
- The read takes at least 100 rows before the join and cuts to the asked number after it.

## What stays unnamed?
- A product's form in the cart or on Express Order: `order_item_7_quantity_number_1_form_field_9`. Its field belongs to a product, not to the page, so the page cannot vouch for the number.
- Fields that are no `form_fields` row on the system layouts of checkout, account and address pages: their internal name (`first_name`).
- A radio button of a table question: the field's name, not the row's statement.

## Tested?
- `tests/page_trouble_test.php`.
