---
name: api-catalog-recycle-bin
description: How the external API treats products and product groups in the catalogue's Recycle Bin: what is listed, what a group's product_ids and in_use count, when a group delete is refused for binned subgroups
---

## Which columns mark a binned record?
- `products.recycled` and `product_groups.recycled` (`'1'` in the bin). `api_catalog_bin_columns()` (`includes/api/resources/products.php`) is true only when both columns exist; every filter below is skipped without them.
- Binning (`pg_catalog_bin_statements()`, `includes/fn/ecommerce.php`) writes `enabled = 0` and keeps the old value in `recycled_enabled`; a product's rows in `products_groups_xref` and `products_attributes_xref` are kept so that restoring it puts it back where it was.

## What do the catalogue routes show of a binned record?
- `GET /products` and `GET /product-groups` do not list it; `GET /products/{id}` and `GET /product-groups/{id}` still read it, with `recycled: true`.
- `GET /inventory` does not list a binned product either, not even with `product_id` (`api_inventory_list_where()`). Symptom it fixed: a stock sync reading `/inventory` kept sending the stock of products the shop no longer sells.
- `POST /products/{id}` and `POST /product-groups/{id}` answer 409 `already_recycled` for a binned record, before the dry run, as Edit Product and Edit Product Group neither save nor delete one (`api_catalog_row_binned()`). Symptom it fixed (bug hunt of the Site API routes): `enabled: true` switched a binned product on while its group rows waited for the restore, and the shop sold it from the bin; on a group the status cascade switched its sub-groups on too.
- Filing a binned product into a group (`POST /product-groups` `product_ids`, `POST /product-groups/{id}/products` `add`) is refused with 422, as if there were no such product (`api_product_group_product_ids()`).

## Does a group's product_ids include binned products?
- No (since #1046). `api_product_group_extras()` joins `products_groups_xref` to `products` with `products.recycled = '0'`, so `product_ids` (the group's variants) leaves a binned product out, and `attributes[].options[].in_use` no longer counts the options only it carries. Symptom it fixed (#876): a connector building variants from `product_ids` published a product the shop no longer sells, and a size only that product had showed as in use.
- The inner join also drops link rows whose product no longer exists.

## When is a group delete refused for its subgroups?
- `POST /product-groups/{id}/delete` (and `DELETE`) answers 409 `group_not_empty` while live groups sit inside it. With `permanent: true` the groups inside it that are in the Recycle Bin count too ("…inside it in the Recycle Bin. Delete those from the Recycle Bin first."). Symptom it fixed (#875, PR #1236): the parent went, the binned child kept `parent_id` of a group that no longer existed, and once restored it was missing from the catalog tree.
- The Catalog Manager's restore (`explorer_catalog_restore`) puts a group whose parent is gone or is in the Recycle Bin under the root group (`parent_id = '0'`) and says so ([[catalog-restore-parent]]).
