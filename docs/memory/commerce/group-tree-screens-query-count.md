---
name: group-tree-screens-query-count
description: Featured & New Items and the Catalog Manager's list read the product groups and their products together, not twice a group: which function reads what, figures before and after
module: ecommerce
---

## Does a screen that walks the product group tree ask the database for each group?
- No. One query reads the groups and one reads their products, whatever the number of groups.
