---
name: product-choice-by-kind
description: The designed product page draws a choice by its attribute's kind (colour dot, swatch picture, buttons) and strikes an option no variant has; the function both product pages share (#21111)
module: product_attribute_choice
---

## Which function draws one option by its kind?
- `pg_product_attribute_option_label()` in `includes/fn/product_attribute_choice.php`, for the designed and the classic product page; `pg_product_attribute_option_styles()` holds its styles, in px (the shipped classic theme's root font is 10px, where a rem is too small), `pg_product_attribute_looks()` reads what a set of attributes needs (colours, pictures the visitor may open) in one go. The file is required by its callers, never by `functions.php`.
- The canvas twin is `_sdVariantOptionLabel()` in `style_designer.src.js`, byte for byte: change both.

## Which style does an attribute take?
- A `color` is a dot (a second colour in the other half), a `swatch` a small picture, a `button` a button; `text`, `number` and `yesno` stay the list, in the same markup as before the kinds.
- An option without a colour, or whose picture is deleted or in a folder that is not public, is a button with its label: the server refuses such a picture, and it would be drawn broken. A signed-in visitor gets the button too.
- The widget's "Variant picker style" wins when a designer set one, "Dropdown" too. Empty means "By the kind of the attribute", the first choice of the setting.
- In a Variant Attribute element the stored default `select` cannot be told from a chosen one, so it means by the kind; radio, button group and button list win.

## When is an option struck through?
- `pg_civ_variants.js` holds each option against the options chosen in the attributes before it, in page order: with no variant behind it, it is struck, cannot be chosen and its name says "Not available with {option}". The one earlier option that rules it out alone is named, else all of them.
- The first attribute is never struck, so a visitor can always leave a combination. Held against every other attribute, a set with few variants would close nearly all options.
- A chosen option that stops fitting stays chosen and struck, and does not count for the attributes after it; Add to Cart is closed as for any combination that does not exist.
- An option that exists and is out of stock is not struck.
- Without scripts nothing is struck: the server refuses the combination ([[designed-options-posted]]).

## What does a screen reader get?
- Real radio inputs in a `role="radiogroup"`: one tab stop, arrows move and pass over struck options. A native radio says its own checked state; `aria-checked` on it is not allowed, so none is printed. The chosen one has a ring beside its colour.
- The chosen option's name stands after the attribute's title (`data-pg-civ-attr-chosen`), `aria-live="polite"` in the first copy only.

## Where does a quality show its colour?
- The attribute list (`product.attributes`) prints a small mark beside the word of a colour or swatch: the row key `attr_value_drawn` takes the place of `__attr_value` only where it stands as text, never inside an HTML attribute. The key has no leading `__`, as it is no token a designer can pick (`tools/check_bindings.php`).
- The canvas sample row of that list is "Size: M", which has no mark.

## What does it cost?
- Three queries a page whatever the number of options, only when the set has a colour or swatch; none for a shop of text attributes. 72 variants: 102.8 ms before, 105.5 ms after (median of 20).

Tests: `tests/product_choice_by_kind_test.php`, `tests/civ_variants_text_test.php`, `tests/catalog_detail_closed_blocks_test.php`.

Related: [[variant-attribute-element-on-page]], [[product-option-names]]
