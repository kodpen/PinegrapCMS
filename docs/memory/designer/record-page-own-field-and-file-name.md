---
name: record-page-own-field-and-file-name
description: A form's own order_number or paid field wins over the payment column on record pages, lists and e-mails; the <field>__file_name token of a file upload field, and old links reading it
module: widgets
---

## A form has a field called `order_number` or `paid`: which value is shown?
- The visitor's answer, as before the payment columns existed. A form without such a field shows the order it was paid with. The form decides, not the record: an unanswered own field prints nothing (#17751).
- The rule is `pg_sw_form_field_wins()` (submitter_name, order_number, paid). Every other record field still wins over a form's field of its name.
- It is applied when the page is drawn, so saved designs came right without a new Publish.

## Which readers follow it?
- Designed record pages, lists, their filters and drawn e-mails: `pg_sw_yielded_standard_names()` and `pg_sw_apply_tokens()`.
- The classic item and list views: `pg_form_view_standard_fields()` drops the yielded names from the list the layout reads. A saved filter, a sort order and the simple search of a classic list name a standard field outright, so they keep the full list; filtering them too would leave a saved one with no SQL.
- The subject and the plain-text body of a form's e-mails, and every other text `get_variable_submitted_form_data_for_content()` (`includes/fn/content.php`) fills (comment e-mail subjects, application decisions): the same `pg_form_view_standard_fields()`, in `[[...]]` and `^^name^^` (#18095). Before, the payment's value was printed, or nothing for a form without an order.
- A product's additional e-mail page fills the order's own `^^order_number^^` (`pg_order_line_variable_fields()`) before it reads the form, so there that name is always the order's.
- Never had the fault: the API (`values` holds the answers, the payment has keys of its own) and the submitted forms export (the form's fields are columns of their own).

## How does a link show an uploaded file's name?
- `^^plans^^` is the file's address ("/f.pdf"); `^^plans__file_name^^` its name ("f.pdf"), several joined with ", " (`pg_sw_index_form_data()`). A form field that has that very name keeps it.
- In a ready design: `'_bindings' => array('href' => 'plans', 'text' => 'plans__file_name')`. A URL field has no name token: bind both to the field.

## What about a saved design that binds text and address to one field?
- `pg_sw_file_link_names()` swaps the text when it is drawn: only in an `<a>` whose `data-pg-bind` holds both `href:X` and `text:X`, X a file upload field of the form. Hand-typed tokens, attributes, pictures and URL fields stay as they are.

## What is left?
- The editor's binding list does not offer the name token and the canvas draws "Example" for it (`style_designer.src.js`).

## Does a member's page link skip the Recycle Bin?
- Yes: `_pg_member_page_url()` answers '' for a page that is gone or lies in the bin, so no link is drawn. A record list's detail link and the product page link do not yet (#18096).

## Tests?
- `tests/record_page_own_fields_test.php`, `tests/form_mail_own_fields_test.php` (e-mails).

Related: docs/memory/designer/submitted-form-system-fields.md
