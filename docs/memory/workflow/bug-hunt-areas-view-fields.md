---
name: bug-hunt-areas-view-fields
description: The bug hunt of the View Fields screen (view_fields.php, 2026-12-06): a posted page_id past the folder check, Edit Layout's lost page style, the empty product heading; what read clean, what was left
---

## Which area was hunted?
- `view_fields.php`: the fields list of a custom form, a billing or shipping form (Express Order's two), a designer form, a product form and a variant set's form template; the form type and its name, the folder and e-commerce rights, the quick edit's answer, the Create, Edit Layout, Generate Layout and Preview links, the edit link of each field. `includes/fn/field_list.php` and `includes/forms/field_form.php` were read only where the screen calls them.

## What was fixed?
- The page form's filter and the Express Order form type were read from `$_REQUEST`. A quick edit posts to the screen's address, and a posted `page_id` won over the address: the list and the change reached a page whose folder access was never checked. Both come from `$_GET` now, the form type through `pg_field_form_page_form_type()`.
- Edit Layout read `$row['page_style']` after the form name lookup had reused `$row`: a page on a visual design with a custom layout opened the legacy layout editor, not the designer's layout tab, and the read logged an undefined key. The page style is kept from the page row.
- A product with no short description had an empty toolbar heading and the title " | Edit Product Form"; the product name stands in.
- Tests: `tests/view_fields_screen_test.php`.

## What was read clean?
- The 404 for a missing page, product or variant set, the refusal of a page with no form, the designer form's read-only list (no Create, Delete Selected or select column), the billing and shipping form type pin, the variant set's `form_type = 'product_group'` pin, the form name fallbacks, the access-denied log, the field edit link (send_to, product and variant set ids), the Create link's form type, the hidden ids Delete Selected posts, the notices removed once printed.

## What was left?
- `delete_fields.php` reads the Express Order form type from `$_REQUEST` too; it is another screen's file and its form type comes with its own page check, so it was not changed here.

## What was not run?
- Unit tests and `php -l`; the screen was opened on a sandbox (see the PR's Screen check).

Related: docs/memory/designer/custom-form-options-and-rules.md, docs/memory/commerce/checkout-form-fields-form-type.md, docs/memory/workflow/bug-hunt-areas-form-field-form.md, docs/memory/workflow/bug-hunt.md
