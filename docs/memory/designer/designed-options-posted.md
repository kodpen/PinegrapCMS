---
name: designed-options-posted
description: Designed product page: the options are posted as attribute_<id> and the option seen chosen decides the product added to the cart, with and without scripts (#19180, PR #19520)
module: classic_catalog, widgets_catalog
---

## What did a visitor without scripts get?
- The variant drawn first, at its price, whatever was chosen: the lists had no `name`, and only `pg_civ_variants.js` changes the form's hidden `product_id`.

## What does the page post now?
- `_civ_expand_variant_attr_markers()` names the list `attribute_<id>`. In the radio and button styles the radios carry the name and the hidden list beside them has none, so an attribute is posted once. A design that places the attributes twice posts `attribute_<id>_2` from the second copy.
- The canvas twin `_sdVariantAttrHtml()` (`style_designer.src.js`) prints the same names.

## How is the product found?
- `catalog_detail.php` asks `pg_catalog_designed_options_product()` (`includes/fn/classic_catalog.php`) when the form posts a `product_id` and no `page_id`. The classic page always posts `page_id`: its script hides attributes that do not matter, so its product is not compared.
- The posted product stays when it has the posted options: that is every add with scripts, and a page left as it was drawn. Else the options are looked up in the variant set the page drew: the one the address names, or at a product's own address the one the widget reads (the same query in both places: change both).
- Of two copies, the one that moved away from the option drawn is the choice.
- A page drawn before the names posts no `attribute_`: its product is taken as posted.

## When is it refused?
- Back to the page with a sentence, never the first variant: "No products match this selection." for a combination that does not exist, is switched off or fits two products; "Please make sure you complete the selections." for a list left empty, radios with none picked or two copies that differ. A sold-out variant is found and refused by the stock check, with its name.
- The page then shows the variant drawn first again, in its lists too.

## What stays?
- Without scripts the price on the page is the drawn variant's; the cart shows the chosen one's.

## What may a late stock answer change? (PR #19781)
- `refreshFromApi()` (`pg_civ_variants.js`) opens or closes Add to Cart only for the product the options chosen now name (`chosenPid`, '' when they name none). Before, an answer that came after "No products match this selection." opened the button again.
- Of several requests only the newest one's answer is read. For the variant still shown it refreshes the fields. No answer leaves the button as it is: the server checks the stock.

## How does the button group fit a phone? (PR #19781)
- It wraps (`flex-wrap`), and one word wider than the row breaks (`text-break` on each option), left to right and right to left; the canvas twin prints the same. Before, three wide options ran past a 390 px screen.

Tests: `tests/designed_options_posted_test.php`, `tests/catalog_detail_closed_blocks_test.php` (the twin).

Related: docs/memory/designer/product-option-names.md, docs/memory/platform/visitor-without-scripts-hunt.md, docs/memory/commerce/product-attribute-no-thanks.md
