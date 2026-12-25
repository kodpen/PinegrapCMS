---
name: product-attribute-kinds-classic-page
description: The classic product page (Catalog Detail page type) draws a choice by its attribute's kind over the select that is still posted; struck options, own layouts, a quality's dot
---

## How does the classic product page draw a color, a swatch or buttons?
- `get_catalog_detail.php` prints its rows and selects as ever. For the kinds color, swatch and button, `includes/fn/product_choices_classic.php` gives each option its markup (`look`) in the page's JSON, and `assets/js/pg_product_choices.js` puts a radio group over the select. The select stays the field that is posted.
- Kinds number and yes/no stay a select; an option without its color or picture is a button with its label.
- A page with only text attributes prints the same markup, loads no further file and asks no further query (`tests/product_choices_classic_test.php`).

## Why is `software.init_product_attributes()` not changed?
- It refills each select with the options that exist with all other choices and triggers `attribute_update` on the body. The new script follows that event and works out for itself what to strike. So the script every site loads stays the size it was.

## When is an option struck through, and how does a shopper get out?
- When no product has it with the options chosen in the attributes before its own, in the page's order; the designed page has the same rule. The first attribute is never struck, so no Clear is needed: with Red in S only and Blue in L only, all options against all others would lock the shopper in.
- Its name says "Not available with {option}": the first of those options no product has beside it, or all of them where only together they leave none.
- Choosing an option drops a later choice that does not exist with it (`free()`); the page then picks a later option itself when one is left, as with the selects.
- An option out of stock is not struck.

## What happens with a site's own layout file?
- The script draws only over a `select` inside `.attribute_<id>`. A row without one is left alone; if the script cannot load, the selects stay.
- The chosen option's name is added to the row's `label` or `strong`, whose closing colon is cut first.

## Where does a quality's dot come from?
- `pg_product_choices_quality_lines()`: one query more, only where a product shown has a color or swatch quality. The plain lines (`pg_product_several_lines_of()`), read by feeds and lists, are unchanged.

Related: docs/memory/commerce/product-attribute-kinds-model.md, docs/memory/commerce/product-attribute-no-thanks.md
