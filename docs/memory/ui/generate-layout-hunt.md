---
name: generate-layout-hunt
description: The bug hunt of Generate Layout (2026-12-18): the tax boxes missing from the billing and profile custom layouts, the custom form's Save for Later name and label; what was read clean
module: layouts
---

## Which area was it?
- `generate_layout.php`, `generate_layout_content.php` and the custom layout templates they copy out (`includes/templates/<page type>.php`), held against what each page type's system layout draws and its handler saves. The page layouts hunt of the same day ([[page-layouts-hunt]]) read the editor, links and duplicate side.

## What was fixed?
- Billing Information and My Account Profile: the custom layout had no "VKN / TCKN" and "Tax Office" boxes. The system layouts draw both, the pages pass `tax_number` / `tax_office` as true, and `billing_information.php` / `my_account_profile.php` save them when posted. A buyer or member on a custom layout could not give an invoice tax number.
- Both templates now draw them, after the email (billing) and the fax (profile), with no condition: both pages always ask, and the layout converter (`pg_layout_convert()`) drops an `if` it does not know.
- Custom form: the system layout's Save for Later button was named `save_for_later_button`, but `custom_form.php` takes a post as saved only when `save_button` is in it, so that button sent the form as complete. It now posts `save_button`, as the custom layout always did.
- Custom form layout: the Save for Later label was English text in the template; it is `lang('Save for Later')` now.

## What was read and found clean?
- Every page type `check_if_page_type_supports_layout()` lists has a template, and every `render()` call in a template names a file that exists.
- The four `eval(generate_form_layout_content(...))` lines (custom form, billing, shipping, express order's two) match the search strings the generator replaces, so the copied code has no runtime call left.
- Each template's variables are passed by its page's `render_layout()` call (`order preview` through `$layout_data`).
- Express order's shipping form names (`shipping_<recipient>_field_<id>`) and `$shipping_field` match `prepare_custom_form()`; office-use-only fields are a custom form's only, and its page passes `$office_use_only`.
- Option values and labels are escaped with `h()`; field names cannot carry `<` or `>`.
- The screen saves nothing (copy only), needs the Designer role, and refuses a missing page or a type without a layout.

## What is left?
- Express order neither draws nor passes the tax boxes in either layout, though `express_order.php` saves them; not a layout difference, so left.
- The time field's format hint is put into the generated code in the panel user's language at generation time.

## Tests?
- `tests/generate_layout_hunt_test.php`.

Related: docs/memory/ui/generate-layout-screen.md, docs/memory/designer/page-layouts-hunt.md
