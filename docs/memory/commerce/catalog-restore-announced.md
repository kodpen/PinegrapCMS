---
name: catalog-restore-announced
description: A product, variant or product group restored from the Catalog Manager's Recycle Bin moves its timestamp and announces product.updated or product_group.updated; the only way back out of the bin
---

## What does Restore tell an integration?
- `pg_explorer_handle_catalog_restore()` (`includes/explorer/handle_catalog.php`) writes `timestamp = UNIX_TIMESTAMP()` on every row it brings back, so `GET /products` and `GET /product-groups` list it for `updated_since`, and announces it after the write: `product.updated` for a product and for each variant that comes back with its set, `product_group.updated` for the group and for each subgroup that comes back with it.
- The payload is `{id, name}`, as the other product screens send (`pg_explorer_catalog_announce_restored()`). There is no event name of its own for a restore.
- Only a row that was still in the bin is announced: one restored earlier in the same batch, or a product Undo sends back although the delete refused it, is told nothing.
- Products filed in a restored group are not announced: binning a group never binned them.

## Which symptom did it fix?
- #18202: binning a product sent `product.deleted` with `recycled: true` and an integration dropped it; the restore sent nothing and left the timestamp, so the product was on sale on the site and missing in the integration until somebody saved it.

## Is there another way out of the bin for a product or a group?
- No. Undo of a Delete in the Catalog Manager calls the same `explorer_catalog_restore`; the Site API and the Workspace bin a product or a group but have no restore (the API refuses to write a binned one, [[api-catalog-recycle-bin]]). A new way out goes through the same two steps.

## What is still quiet?
- Binning a group from the panel or the Workspace announces no `product_group.deleted`; only the API does. The restore is announced whichever way the group was binned.

Related: docs/memory/api/api-webhook-stock-events.md, docs/memory/commerce/products-list-bulk-writes.md
