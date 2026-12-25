---
name: offer-deleted-products
description: What an offer does once the product or product group it names is deleted: the products condition comes back empty, All Offers says Incomplete, Save is refused (#17969)
---

## What happens to an offer when its required product is deleted?
- Deleting a product for good takes it out of `offer_rules_products_xref` (`product_builder.php`); the rule row keeps `required_quantity`. A quantity above 0 with an empty list is a condition whose products are all gone, not "no condition".
- `_pg_offer_rule_row_conditions($rule, $product_ids)` (`edit_offer_f.php`, pure) reads it so for the editor, All Offers, quick edit, the dashboard's sentences and the API: a `products` condition with an empty `product_ids` and its quantity.
- Edit Offer shows the condition with no product and "Please select at least one product."; All Offers marks the offer Incomplete with the chip "? × 2"; an unchanged Save, a quick edit and POST /offers/{id}/duplicate are refused. GET /offers/{id} answers `products: []` and `incomplete: true`.
- Symptom before: the editor opened with no condition, the list did not mark the offer, and an unchanged Save wrote `offer_rule_id` 0, which gives the offer to every cart.

## What does the cart do with such an offer?
- It applies to nobody, with an empty cart or a full one, and it is not shown as an up-sell: `validate_offer()` and `check_upsell()` ask `pg_offer_rule_products_gone($required_quantity, $required_products)` (`includes/fn/ecommerce.php`, pure), the same rule the editor reads. The offer is never disabled or deleted by itself.
- Symptom before: every cart got it, an empty one too, as an empty list read as "no product required".

## Is the operator told before the product goes?
- Yes, where a product is deleted for good: "Delete Permanently" and "Empty Recycle Bin" in the Catalog Manager's Recycle Bin add "Offers that need a new product after this delete: ..." with the first five codes and the count of the rest.
- `pg_explorer_catalog_bin_offers()` (`includes/explorer/handle_catalog.php`) sends them with the bin's list as `bin_offers`: an offer whose required products are all in the bin, and one that discounts or gives away a product in it. `catalogPurgeOfferNote()` (`view_folders.php`) names an offer only when every product it waits for is being deleted.
- Not told: Edit Product's Delete (`product_builder.php`) and Products' Delete Selected, which move to the bin and can be undone; the bin's daily purge and `DELETE /products/{id}`, which ask nobody.

## How is it told from a rule that never asked for a product?
- By the quantity: the editor writes 0 for a rule without a products condition. Such a rule stays as it is.
- With some of the products left, the condition holds the ones left.

## And a deleted product or group in a result, or a deleted product group in a condition?
- Those ids stay stored and give nothing at checkout. `_pg_offer_is_incomplete()` counts a result whose product or group no longer exists, and a group condition with no group left, as Incomplete; the chips say "?".
- Edit Offer asks for a product or group on such a result as soon as it opens (`actionClientError()`, `offer_editor.js`). A record in the Recycle Bin still exists and is not Incomplete; a gift off sale or in the bin is not given (`product-off-sale-hunt.md`).

Tests: `tests/offer_required_product_deleted_test.php`.

Related: docs/memory/ui/offer-editor.md, docs/memory/commerce/offer-group-condition.md, docs/memory/workflow/decisions-made-product-226.md
