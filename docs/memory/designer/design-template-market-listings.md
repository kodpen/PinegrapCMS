---
name: design-template-market-listings
description: Marketplace template 1.3.0 (TF4): product lists on the home, categories and gift guide pages, the gift groups, the reference price line, questions on the product page, Track Your Shipment
---

## Which lists do the public pages place?
- All `catalog_listing` widgets of `shop.php` (`$group_listing`, `$group_listings`), `requires` ecommerce, `group_navigation` `variant_sets` (the group's own products and variant sets, [[catalog-list-variant-sets]]), in the group's order, a card opens the product page.
- Home: `home_featured` (the Marketplace group's own products, one a maker; the whole section is the widget) and `spotlight_pieces` (the featured maker's three, small cards).
- Categories: `category_cards_<category>` under each category. Gift Guide: `gift_cards_<idea>` under each idea and `gift_cards_small` (a whole section).
- Before, these cards were drawn by hand, so a changed price or name stayed old on them ([[design-template-widget-map-test]]).

## Where do the gift ideas come from?
- `$gift_ideas` (parts.php): title, words, makers. `shop.php` makes a Gift Guide group under Marketplace with a group per idea (the first four pieces of its makers) and Small gifts (the smallest price of each maker in the site's currency). The operator changes a list by changing the group's products.

## What is on a card?
- `$product_card`: picture, name, description (it names the maker; `pmk-card-text`, eight lines at most, enough for the samples at 390 px), price. `$shop_price`: the price and the reference price line, left out for a product without one.
- The sample products ship no picture, so a new site shows the "no picture" drawing until the operator adds one.

## What is left when the shop is off?
- The sections keep their words and the way to the makers. `ECOMMERCE` false while the template opens does not mean no lists: Publish may switch the shop on ([[design-template-feature-requirements]]). So a page never draws a stand-in for a list by `$shop_on`; it would stand beside the list.
- The footer's Favourites and Track Your Shipment (`track_shipment.php`, guest parcel page) are written only while the shop is on.

## How do product questions stand?
- Widget `product_questions`: a second `comments` widget on `product` (`shows` questions, newest, threaded, depth 1, 10 a page) in the section `#questions` under the reviews. Signed-in visitors ask without a purchase.

## Which tests cover it?
- `tests/design_template_market_shop_test.php` (`…_public_cards_are_catalog_listings`, `…_gift_groups`, `…_product_questions`), `…_assembly_test.php` (spotlight, basket), `…_test.php` (footer).

Related: docs/memory/designer/design-template-market.md, docs/memory/designer/design-template-market-pages.md
