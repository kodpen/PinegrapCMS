---
name: key-codes-hunt
description: Bug hunt of the Key Codes screens and every place a key code is made or read (2026-12-18): what was fixed, what read clean, what was left
module: ecommerce
---

## Which area and files?
- `add_key_code.php`, `edit_key_code.php`, `delete_key_codes.php`, `view_key_codes.php` and its quick edit, `import_key_codes.php`, `includes/forms/key_code_form.php`, the template, the API resource, the offer editor's batch, the affiliate, custom form and WhatsApp key codes, and checkout's reading (`get_offer_code_for_special_offer_code()`, `pg_order_key_code()`). Tests: `key_code_form_test.php`, `key_code_import_test.php`.

## What was fixed?
- A code with a row for two offers (an affiliate's code after the group offer changed) could not be saved on Edit Key Code or the list's quick edit: its own code read "already in use". The stored code is now passed and not looked up (`key-code-shared-form.md`).
- The import compared a line's offer code with PHP's case: `group2` found no row of `GROUP2`, stamped itself on every row of the code and counted a change (`key-code-import.md`).

## What read clean?
- CSRF and `validate_ecommerce_access()` on every screen and the quick edit; escaping of codes, notes and the offer message; the 50-character and offer's-own-code checks; the date reading; the generator (CSPRNG, key codes and offers); the delete-all count and its notice; the API's trim, lengths and update rule; expiry at checkout (`>= CURRENT_DATE()`, the session time zone is PHP's).

## What was left?
- Create Key Code with Quantity above 1 that comes back with an error shows the Key Code field again (the template prints `collapse show` whatever the quantity); its value is dropped by `pg_key_code_form_batch_code()`, so nothing wrong is saved.
- The offer editor's batch (`_pg_offer_key_code()`) checks key codes only, not offers' own codes; a clash of ten random characters is not expected.
- `pg_order_key_code()` and `get_offer_code_for_special_offer_code()` read the first row of a code with rows for several offers (`offer-codes-hunt.md`).

Related: docs/memory/commerce/key-code-import.md, docs/memory/ui/key-code-shared-form.md, docs/memory/commerce/offer-codes-hunt.md
