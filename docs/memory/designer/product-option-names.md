---
name: product-option-names
description: Product page options for a screen reader (#18300): names of the attribute controls and the recipient list, the variant picked said in a status region, the no-match notice
module: widgets_catalog
---

## What names an attribute's control?
- `_civ_expand_variant_attr_markers()` (`includes/fn/widgets_catalog.php`): the list style has the id `pg_civ_attr_<attribute>` and its `<label>` a `for`. The radio, button group and button list styles, and an attribute drawn by its kind ([[product-choice-by-kind]]), are `role="radiogroup"` with `aria-labelledby` naming the label's id `pg_civ_attr_<attribute>_label`.
- A design that places the attributes twice gets `_2`, `_3` … at the end of the ids and names in the later copies (a list: `pg_civ_attr_<attribute>_list_2`), the first copy keeps its own. A choice in one copy is shown in all of them, with one refresh (`showChoice()` in `pg_civ_variants.js`, #18588).
- The canvas twin `_sdVariantAttrHtml()` (`style_designer.src.js`) prints the same, byte for byte: change both.
- The names under which the choice is posted, `attribute_<id>`: [[designed-options-posted]].

## What names the recipient list?
- `aria-label` "Recipient" on the select the `recipient_select` binding becomes; the caption above it is a paragraph of the design. An `aria-label` or `aria-labelledby` the design gives the node is kept instead.

## What is said when a variant is picked?
- `pg_civ_variants.js` puts one empty `role="status"` at the end of the product form when it starts, and fills it after a pick: the short description (else the Product ID / SKU), the price to pay (`price_text` of the payload, plain text) and "Out of stock".
- Nothing is said for the page as it was drawn; the chosen option's name beside the title is a live region of its own. The background refresh says the variant again only when its stock differs from the payload's.

## Where does "No products match this selection." show?
- At the end of the attribute's block (`[data-pg-civ-attr-wrap]`), or of the picker the widget adds by itself, with `role="alert"`. It goes with the next choice, also when that choice is "Select...".
- Symptom before: with the attributes placed by the design, Add to Cart was dimmed with no reason. The notice went into the `<select>` itself (the hidden mirror list of radios and buttons), which draws nothing put inside it: 0 x 0 px in Chromium. In the widget's own picker it was seen but not said.

## Which button is lit?
- Only the option picked: a pick moves `.active` between the labels of the button styles. The server puts it on the option drawn first, and before, that button stayed lit beside the one picked.

## What holds it?
- `tests/product_option_names_test.php`, `tests/civ_variants_text_test.php` (under Node), `tests/catalog_detail_closed_blocks_test.php` (the twin).

Related: docs/memory/designer/widget-accessible-names.md, docs/memory/designer/variant-switch-text-values.md, docs/memory/designer/catalog-detail-variant-price-blocks.md
