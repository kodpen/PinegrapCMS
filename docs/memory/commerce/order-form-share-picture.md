---
name: order-form-share-picture
description: Where the share picture (og:image) of an Order Form page comes from: the product group of the drawn form, else of the page's own settings; the same reading for a Catalog page without its region
module: shop_pictures
---

## Which picture does an Order Form page share?
- The picture of the product group whose form the page draws. A region that names another Order Form page counts: that page's group is shared, the last one drawn when there are several.
- Where the page draws no form, the group of its own page type settings: a design without `<system></system>` (custom or from the visual designer), a region that names a page of another type, or a page the visitor may not open.
- `pg_order_form_share_picture($page_id, $group_id)` (`includes/fn/shop_pictures.php`) decides; `get_page_content.php` gives it null while no region has drawn a form.
- No picture while the shop is switched off or the group is switched off: the form lists nothing then. The site's default picture stands there.
- Whether the group is closed to the visitor is not asked: an Order Form page itself lists its group (`pg_catalog_reach_listers()`), so who may open the page may see it.

## What was wrong before?
- The group was a variable set only by the region: without one the log had "Undefined variable $order_form_product_group_id" at every view, and the page shared no picture though its group had one (#22049).

## And a Catalog page whose design draws no catalog?
- Its title, description and share picture come from the group of its own settings, not from the shop's top group; the top group only where the settings name none. `$catalog_product_group_id` in `get_page_content()` is null until a region draws a catalog.

## When does a page's head name a product group?
- The head of a page names a product group only while the group is on: title, description and share picture, in every language. Else the page keeps its own title and description. `get_page_content()` reads `enabled` in the query that reads the group's texts, so it costs nothing more; a parent that is off does not count, as the page itself does not ask it.

## What does it cost?
- One query for the group, none when the drawn form has no group. A page that now has a picture adds the reads of its file (sandbox: 88 queries before, 91 after, 2026-12-27).

Test: `tests/order_form_share_picture_test.php`.

Related: docs/memory/commerce/shop-off-order-form-feed.md, docs/memory/commerce/storefront-draws-no-deleted-picture.md, docs/memory/platform/structured-data-open-graph.md
