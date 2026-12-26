---
name: product-group-pictures
description: A product group's pictures from the Workspace (product_group images) and the API (images on product_groups.create and update) - cover and the rest, refusals before the write (PR #20301)
module: product_group_pictures
---

## Where are a group's pictures kept?
- The cover in `product_groups.image_name`, the rest in `product_groups_images_xref`, a table with no order column: only the cover's place is certain.
- `pg_product_group_pictures()` reads them as one list, the cover first; `pg_product_group_pictures_save()` writes the whole list.

## How are they changed?
- `images` is the whole list, the cover first, at most 30; an empty list takes them all away. Workspace: the `product_group` kind, on create and update. API: POST and PATCH of a product group; the record gives them as addresses.
- Only pictures already on the site: file names, and in the API their addresses on the site too. The checks are a product's own (`ws_pr_check()`, `api_products_images()`).

## What is written first?
- A refused picture stops the change before anything is written, in a rehearsal too, and `images` alone is a change.
- The pictures are written before the group's sale switch, which reaches its child groups and products.

Related: docs/memory/commerce/catalog-group-writer.md, docs/memory/commerce/product-own-picture.md, docs/memory/commerce/variant-set-later-changes.md
