---
name: checkout-form-fields-form-type
description: The custom billing and shipping form readers take only the form_fields rows of their own form_type, so a page type change cannot turn a custom form's fields into checkout fields (#13895).
---

## Which rows does a billing or shipping form read?
- Only `form_fields` rows of the page with its own `form_type`: `'billing'` on a Billing Information page, `'shipping'` on a Shipping Address & Arrival page, the chosen one of the two on an Express Order page.
- The condition comes from `pg_field_form_page_type_filter($page_type, $form_type)` in `includes/forms/field_form.php` (pure; `tests/field_form_test.php`). `pg_field_form_filter()` adds it, so "Edit Custom Billing Form" / "Edit Custom Shipping Form" (`view_fields.php`, `add_field.php`, `edit_field.php`) list and number only those rows.
- A custom form page is not pinned: it still reads every row of the page.

## Why (#13895)?
- A page type change keeps the page's `form_fields` / `form_field_options` rows on purpose (`pg_page_type_change_leftovers()`), so a page set back to Custom Form finds its fields again. Nothing is deleted.
- Before the filter, a custom form page set to Billing Information with "Custom Billing Form" on showed the old custom fields on the checkout's billing step and on "Edit Custom Billing Form". The `'custom'` rows now stay hidden there.

## Can an older site have billing or shipping rows with an empty form_type?
- No. `upgrade_to_2017_2_1()` (`includes/migrations/legacy.php`) added the column and set every row from its page's type at that time; every writer since writes the type (`add_field.php` from `pg_field_form_page_form_type()`, page and template copies copy the whole row). A row left `''` by that step belonged to a page that was not a billing or shipping page then, which is the same leftover case.

## Which readers are still to be pinned?
- `get_form_info()` (`includes/fn/content.php`, the checkout's system layout and the billing / shipping widgets) and `submit_custom_form()` (`includes/fn/custom_form.php`, the save of a submitted billing or shipping form) pin `form_type` only on an Express Order page. They take `pg_field_form_page_type_filter()` in a follow-up of #13895.
