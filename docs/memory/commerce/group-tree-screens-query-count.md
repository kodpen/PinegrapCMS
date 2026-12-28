---
name: group-tree-screens-query-count
description: Featured & New Items and the Catalog Manager's list and tree read the product groups and their products together, not twice a group: which function reads what, the figures before and after
module: ecommerce
---

## Does a screen that walks the product group tree ask the database for each group?
- No (#20938). Before, both screens below asked twice a group.
- Edit Featured & New Items: `get_items_that_can_be_featured_and_new()` reads the live groups in one query and the products of the groups it opens (browse groups reached from the top) in another; `add_items_that_can_be_featured_and_new()` puts the rows in order from memory.
- Catalog Manager, list, Variant Sets, Recycle Bin and tree: `pg_catalog_groups_count_together()` reads the memberships of the drawn groups and of all under them once. `pg_catalog_group_stats()` and `pg_catalog_direct_product_count()` then answer from it.
- A new screen that draws several groups calls `pg_catalog_group_items($rows)`, or counts them together first. A group nobody counted still asks for itself.

## What was measured?
- Sandbox, MariaDB; queries, CPU ms of PHP and time ms, before → after.

| Screen | Only the root | 45 groups under the root | 45 in levels, 20,000 products |
|---|---|---|---|
| Featured & New Items | 40→38 | 121→38, CPU 16→14, 34→22 ms | 114→38, CPU 146-157→164, 258-287→270-275 ms |
| Catalog Manager, list | 27→26 | 117→26, CPU 10→4 | 43→26, CPU 12→24, 178-190→92-98 ms |
| Catalog Manager, tree | 18→18 | 63→19, CPU 5→3, 14→7 ms | 26→19, CPU 5→17, 86-90→71-76 ms |

- With 20,000 products PHP does the adding up, so its CPU rises while the time falls (Featured & New Items: the same within the noise; its cost there is the rows, not the queries).

## What stays as it was?
- Order, nesting, counts, a product in two groups of a subtree counted once below a group and each listing among the group's own.
- A group whose parent is gone, in the bin or in a loop is not in Featured & New Items; asked from inside a loop, the walk ends.
- Two products with the same name and place stand by id; before, the database chose.
- A product's list of groups (`pg_catalog_attach_memberships()`) sorts by name alone: two groups of one name may change places between two answers. Not changed here.
- Test: `tests/group_tree_queries_test.php` (a shop in SQLite, 1 and 45 groups).
