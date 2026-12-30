---
name: design-template-prices-beside-text
description: Ready designs: a shop price beside a sentence is a one-price listing, which amounts stay typed, and a product card's picture or icon in Bike Shop, Music, Sports Club, Brewery
module: design_template_prices
---

## How does a design say a shop product's price beside a sentence?
- The sentence names no amount ("a deposit per traveller, paid once we confirm your places") and a small listing under it draws the price: `pg_design_template_price_widget($slug, $group, $row, $sku)` in `includes/fn/design_template_prices.php`. Without a SKU it shows the group's lowest price, with one that product's (`show_if` on `__name`).
- It is a `catalog_listing`, so currency, tax display and discount are the shop's; the helper adds the stock note and the reference price line every shop price has, so the row is a block (`div`), never a `p`. A deleted or switched-off product draws nothing: label and unit sit inside the row and leave with it. The empty message is a space, else "No products found." appears.
- `requires` ecommerce: a site without the shop keeps the sentence alone.
- Before, Zoo's Adopt page kept "$40 a year" when the shop's price was changed to 45 (#22785, PR #23640). Only sites made from the designs afterwards get this.

## Which designs use it?
- Travel, Wedding, Photo: `deposit_from`, on every page that spoke of the deposit's range. They read the child group Deposits, as the shop's group also holds gift cards, which would be the lowest price.
- Zoo: `adopt_price_<level>`, each the price of one named adoption (the Reticulated Giraffe's), so change a level's SKU there when that product goes.
- Events: `passes_from`. Coworking: `day_pass_from`, `resident_from` in the home's ways in; the other ways show the spaces' own prices.
- Two copies of a group with the same name on one site: the design's widget takes the group already there, so a site holding Zoo's Tickets shows those under Events' "Starting at".

## Which typed amounts stay?
- A service's own price, booked and not bought: Bakery's classes, Bike Shop's workshop and fits, Photo's packages. Their vouchers are other products.
- Charity's gifts ("Give $50"): the visitor chooses the amount; it is a sum given, not a price asked.
- Travel's tours and Wedding's packages: the price of the tour, not of its deposit.
- `tests/design_template_shop_prices_test.php` reads every design and refuses a shop price in a page's text; an exception is listed there with its reason.

## When does a product card show a picture?
- In Bike Shop (shop and home rows), Music, Sports Club and Brewery the card draws the product's picture, 4:3 and cropped, with `__short_description` as its alternative text, and the icon tile only when there is none (`show_if` on `__image_url`, `empty`). The sample products carry no picture, so a new site opens with icons.
- The frame has its ratio before the picture loads, so nothing jumps. The heart has the page's background, as it now lies over a picture.

Related: [[design-template-sample-prices]], [[design-template-home-own-prices]], [[design-template-widget-map-test]]
