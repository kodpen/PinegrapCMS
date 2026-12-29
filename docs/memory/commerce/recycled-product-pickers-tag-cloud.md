---
name: recycled-product-pickers-tag-cloud
description: A product in the Recycle Bin leaves the deposit product and form fee product lists and the Tag Cloud; what a setting that already names it shows, and why the cloud is filtered where it is read
module: booking_settings, widgets_tag_cloud, form_payments
---

## Which products do the deposit and the fee product lists offer?
- Settings › Bookings, "Deposit product", and Custom Form Settings, "Payment": every product outside the Recycle Bin (`pg_catalog_bin_live_sql()`). A product that is only off sale stays in both lists: shops charge deposits and fees as hidden products.
- A deleted product the setting already names stays selected, marked "(deleted)", so a save does not move the setting; a service or a form that names another product is not offered it (#18635). The form's product is the picker field since #23441 (`designer/custom-form-fee-product.md`): the deleted one keeps its name with the Recycle Bin note.

## Why does a deleted product's keyword leave the Tag Cloud?
- The cloud leaves out the keywords of products and product groups in the Recycle Bin where it reads them (`pg_tcw_binned_item_sql()`, `includes/fn/widgets_tag_cloud.php`), for the classic `<tcloud>` region and the Tag Cloud widget alike. Before, it offered a word whose search found nothing (#18634).
- Filtered at the read, not deleted on the way into the bin: every way in (Catalog Manager, products list, API, Workspace, import undo, a variant set) and the products already in the bin are covered by one condition, and a variant set's own keywords, which sit on its group, come back with it.

## Why does Restore still write keywords?
- Saving a product group rebuilds its cloud and drops the rows of products that are off, binned ones included. `pg_explorer_handle_catalog_restore()` therefore calls `pg_tag_cloud_follow_products()` for the products and variants it brings back; it writes only the missing rows, and no words for a product that was off sale when it was deleted.

Tests: `tests/recycled_product_pickers_test.php`.

Related: docs/memory/designer/tag-cloud-widget.md, docs/memory/commerce/product-off-sale-hunt.md, docs/memory/designer/custom-form-payment.md
