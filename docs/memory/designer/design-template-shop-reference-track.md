---
name: design-template-shop-reference-track
description: Store 1.5.0, Boutique 1.5.0, Bookshop 1.6.0, Hello 2.8.0: own product cards print the reference price line, the footer links Track Your Shipment, the store sells gift cards
---

## What do the shop templates' own cards print?
- Each template's `$price($class)` is a `div` named "Price" holding the price (`__price_formatted`, which already carries the struck-through old price under an offer) and a "Reference Price" line: `__reference_label` then `__reference_price` (`commerce/product-reference-price-storefront.md`).
- The line is `pg-hide-if-empty small fw-normal text-body-secondary`, not `d-flex`, so it stays centred in the Boutique's centred cards; both tokens are empty without a reference, and the box is left out ([[widget-hide-if-empty]]).
- The Salon's gift cards (1.5.0), the Online Courses' cards, lines and buy boxes (1.4.0) and the Events' pass cards (2.2.0) print the same line. These three link no parcel lookup: nothing they sell is shipped.
- So do the Restaurant's and the Theatre's cards, without the lookup, and the Sports Club's, which links it for its kit ([[design-template-sportsclub-map-favourites]]).
- Only the templates' own card trees (home listings, the Boutique's gift guide, the Bookshop's shelves). The shop and product pages keep the editor's layout (`'tree' => 'starter'`). Hello has no own cards.

## Where is the guest parcel lookup linked?
- A footer link "Track Your Shipment" (the page's own title) to `track_shipment.php` in the software folder: `$track_url` = `OUTPUT_PATH` . `OUTPUT_SOFTWARE_DIRECTORY` . `/track_shipment.php`, built in the template file, since the placeholders name only template pages.
- Store: Help list after Shipping & Returns. Boutique: Customer Care after Care guide. Bookshop: the links column before Support Center. Hello: only with the shop on (`$shop`), as its Favourites link.

## What did the store get?
- A Gift Cards group (`gift_cards`, under Store, `sort_order` 5) with `PGS-5001` "Store Gift Card" and `PGS-5002` "Large Gift Card", made with `'gift_card'` and the plain-text code e-mail, as the Boutique's ([[design-template-boutique]]); picture `gift-card.jpg` (bi-gift on lilac). Not in `$categories`: the footer's Shop list links it.
- A product bundle, the review's other candidate for the store and the bookshop's boxed set, is not placed: the catalog key cannot make a bundle's contents (`commerce/product-bundles.md`).

## Which `features`?
- Store, Boutique and Bookshop already listed `commerce`. Hello lists none: its shop is optional ("with the shop on"), so Publish does not switch the shop on for it.

## Which test covers it?
- `tests/design_template_shop_reference_price_test.php` (every price in a catalog card tree has the line, footer link, store gift cards); `tests/design_template_hello_test.php` (no lookup link without the shop). No sandbox run: the line appears only for a product under an offer or with a compare-at price.
