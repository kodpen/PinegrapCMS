---
name: design-template-launch-shop
description: Phone Launch Site template 2.2.0 (TF3): every price is a catalog listing's, a group per model, reviews with stars and questions on the product page, the reference price line, parcel lookup links
---

## Where do the prices on the pages come from?
- From the shop's products, never from text. `price_<model>` (a `catalog_listing` of the model's group, one row, price ascending) prints "From $799.00" on the home hero and model cards, the compare heads and the spec table heads (camera, specs, compare). `$price_from($model, $class)` in `parts.php` places it in a box of the place's own look.
- Until 2.2.0 the pages wrote the price table's figures: a price changed in the catalog, or an offer, left the pages wrong.
- Its `empty_message` is one space: `''` makes the listing print "No products found." in the middle of a card. The box is `pg-hide-if-empty`, so with no size on sale nothing is left.
- "From %s" is split around its `%s` into the words before and after the price node, as languages put them on either side.

## How is the catalog built?
- `phones` holds no product of its own; `phone_mini`, `phone_one` and `phone_plus` under it hold the sizes. A site that has the older Phones group gets the three groups, its products found by SKU.

## What does the buy page show?
- Each model's `buy_<model>` listing: a line per size with its name (the link to the product page), price and Add to cart. It replaced the hand-drawn size list and the separate "Order online" section, which said the same twice.
- The accessories are the `accessory_catalog` listing, shared with the Accessories page. A listing has no icon per product, so every card carries the same bag icon.
- Without the shop: storage sizes and colours in words, no price, no empty box.

## What is on the product page?
- Under the product, `product_reviews` (stars, only a customer who bought it) and `product_questions` (anyone signed in), as in the shop templates ([[product-questions]]).

## Where is the reference price and the parcel lookup?
- `$shop_price()` prints the reference price line under every listing price ([[design-template-shop-reference-track]]).
- "Track Your Shipment" is under the order, and in the footer's Support column when the shop is on as the template is opened.

## What is left to the product?
- `_pg_tpl_catalog()` (`includes/fn/designer.php`) makes no group while the shop is off, though Publish then switches it on. The listings get group 0, every product of the site: the pages say "From $0.00". It holds for every template with `commerce`; the lines that fix it are in the body of #17513.
- The product page keeps the editor's layout, which prints no reference price line.

## What was opened, and which tests cover it?
- Sandbox, published: home, buy, compare, camera, specs, accessories and product in berry, royal, lavender × minimal, pill × light, dark at 1440 and 390 px, `pg_contrast.js` clean; a review, a question, a compare-at price, Add to cart, the lookup, the shop off.
- `tests/design_template_launch_shop_test.php`, `tests/design_template_launch_assembly_test.php`, `tests/design_template_widget_map_test.php` (Launch left its list).

Related: docs/memory/designer/design-template-launch.md, docs/memory/designer/design-template-feature-requirements.md
