---
name: product-group-open-parent
description: No product group opens under a parent that is gone or in the Recycle Bin (New product, import, design template); upgrade step 11.0.347 moves the lost ones of older sites under the root
---

## Where does a new group go when its parent is gone or in the bin?
- Under the root group, and the answer says so in one sentence. `pg_catalog_open_parent()` (`includes/fn/ecommerce.php`) decides it: the measure is `pg_product_group_form_parent_ok()`, the one Create Product Group asks, over the parent's row read at that moment (never `pg_catalog_group_map()`, which is kept for the request and does not hold a group made in it).
- Create and Edit Product Group still refuse such a parent and keep the form: their list can be chosen from again.

## Which symptom did it fix?
- #18442, #18203: a live group under a binned or missing parent is in neither the catalogue tree nor the Recycle Bin.
