---
name: bug-hunt-areas-product-attribute-form
description: Bug hunt of the product attribute screens and product_attribute_action.php, 2026-12-08: edit id gate, action text lengths and posted lists, option labels for translation
---

## What was looked at?
- `includes/forms/product_attribute_form.php` (cards, options list, name and option checks, delete confirmation), `add_product_attribute.php`, `edit_product_attribute.php`, `product_attribute_action.php` (the product screen's New Attribute dialog and inline option add), `init_product_attribute_options()` in `backend.src.js`, and the attribute part of the catalog extraction in `includes/translate/content.php`. Tests: `tests/product_attribute_form_test.php`.

## What was fixed?
- Edit Product Attribute's gate read `$_REQUEST['id']`, while delete and save acted on the posted `id`. Where `$_REQUEST` follows `EGPCS`, a cookie `id` naming attribute A with a posted `id` of B loaded A's options, then a save "removed" them: A's `products_attributes_xref` rows were deleted while the options stayed.
- The screen now reads `$requested_product_attribute_id` (`$_POST` on a submit, `$_GET` on the form) and every load, delete and save uses that `$id` (`core/record-gate-request-id.md`).
- `product_attribute_action.php` checked no length: a name over 100 or a label or option label over 255 characters was cut on save without an error, so a name cut to an existing one passed the name check and a cut option label could equal one the attribute already had. It now answers with the screens' messages through `pg_product_attribute_form_long_text()`.
- The same action trimmed `$_POST` values unchecked: `name[]=` or `option_label[0][]=` threw a TypeError, an HTML error page where the dialog reads JSON. `pg_product_attribute_form_posted_text()` reads a list as no text.
- Attribute option labels were never offered for translation: the extraction asked `pg_tr_has_column('product_attribute_options', 'attribute_id')`, a column the table lacks (it is `product_attribute_id`), so only the attribute's title was stored. The query now reads `product_attribute_id AS attribute_id`.

## What read clean?
- The options list printed into the script (`JSON_HEX_*`), the cleaned options, the duplicate fold (`KIRMIZI` = `Kırmızı`), option updates scoped to the attribute, a removed option's product links and group defaults, the token and role checks of both screens and the action, the action's missing or unknown `attribute_id` ("Page not found."), the sent-back form keeping the typed options, move up/down and the Summary count.

## What was left, and why?
- None of the screens refuses a second 'No Thanks' option on one attribute; whether one attribute may have two is product behaviour, not a fault found here.
