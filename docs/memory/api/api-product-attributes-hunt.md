---
name: api-product-attributes-hunt
description: Bug hunt of the Site API product attribute routes (/product-attributes): what was fixed, what read clean against the attribute screens, what was left
---

## What was looked at?
- `includes/api/resources/product_attributes.php` (list, get, create, update, delete and its `POST …/delete` twin), the five route rows in `includes/api/schema.php`, the `ProductAttribute` / `ProductAttributeOption` objects in `includes/api/openapi.php`, held against `add_product_attribute.php`, `edit_product_attribute.php` and `includes/forms/product_attribute_form.php`. Tests: `tests/api_product_attributes_test.php`.

## What was fixed?
- Two option labels that differ only by a Turkish capital I (`Kırmızı` and `KIRMIZI`, `İnce` and `ince`) were accepted by create and update: the API folded case with `mb_strtolower()` only, while the attribute screen refuses them (`commerce/product-attribute-options-save.md`). The shop then showed two options reading the same in the variant picker. Both checks now use the screen's fold, `pg_product_attribute_form_label_keys()` (#16662).
- Update holds only the labels the call adds or renames (`pg_product_attribute_option_plan()`, shared with the Workspace in `includes/fn/product_attribute_write.php`) against the attribute's other labels.
- Twins stored before #16662 stand until one is renamed or removed: they no longer turn a name-only call or an unrelated new option into 422 "given more than once" (#16692). A label meeting an option the call leaves alone is 422 naming that option's id and label (kind `taken`); two sent labels meeting each other stay "given more than once".
- An API rename wrote only the new name into the Site Log line, so a search for the old name found nothing. The line now reads `old → new` (`api_product_attribute_log_name()`), as the attribute screen writes it.
- The update route answers 409 `name_taken` but its description did not say so; it now does, and both write routes say how labels are compared.

## What read clean?
- Options are removed only through `remove_option_ids`; leaving one out keeps it. A removed option takes its `products_attributes_xref` rows, and a product group's `default_option_id` pointing at it becomes 0, as on Edit Product Attribute.
- An option id of another attribute (change or remove) is 422; an option both changed and removed is 422; an update leaving no option is 422 "Please add an option.".
- Delete without `force` on an attribute that a product or a product group uses (Recycle Bin included) is 409 `attribute_in_use` and removes nothing; with `force` it deletes the same four tables as the screen. The dry run stops after every check.
- Name uniqueness: trimmed, checked in SQL under `utf8mb4_unicode_ci`, so a case twin is 409 `name_taken`; renaming to the attribute's own name in another case is allowed. Lengths 100 / 255 are the router's `max_length`, matching the columns.
- Options are listed by `sort_order, id`, the screen's order; new options go at the end. Attributes are listed by id (documented `sort` oldest/newest), cursor paged with `list_order.php`.
- Scopes: `products:read` for list and get, `products:write` for the writes. Every presented field is declared in the schema, in order.

## What was left, and why?
- Reordering options stays on the attribute screen (the route's description says so); no API field for it.
- Neither the API nor the screens refuse a second 'No Thanks' option on one attribute (product behaviour, see `core/product-attribute-form-hunt.md`).
