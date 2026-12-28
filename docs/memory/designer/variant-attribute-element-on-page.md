---
name: variant-attribute-element-on-page
description: Variant Attribute element on the site page (#18422): drawn at its place in its own style, its marker, the test that every content type the designer places has a render case
module: designer
---

## What does the element do on the page?
- `_render_content_html()` (`includes/fn/designer.php`, case `variant_attr`) prints the marker `<!--pg-variant-attr:…-->` made by `_pg_variant_attr_marker()`: the settings as JSON in base64. The product page widget puts the attributes' controls in its place (`_civ_expand_variant_attr_markers()`, `includes/fn/widgets_catalog.php`).
- One element draws every attribute of the product group; it has no setting for a single attribute.
- A layout with the element gets no picker of the widget's own, and "Variant picker style" does not reach the element: its own style and classes count. Its default style draws each attribute by its kind ([[product-choice-by-kind]]).
- A product without variants draws nothing for it. Outside a product page widget it prints nothing a visitor sees (a comment in the source, like the Breadcrumb element's), and the widget adds its own picker.

## Which symptom did it fix?
- The page render had no case for the type: the element drew nothing, and the widget added its picker before the recipient block or Add to Cart, in the widget's style.
- After the upgrade a stored layout with the element shows the attributes at the element's place and in its style. That is meant.

## What must stay the same on both sides?
- The marker is the designer's own (`CONTENT.variant_attr.toHTML()`, `_sdVariantAttrCfg()`) byte for byte: an empty field takes its default, slashes and letters beyond ASCII are not escaped.
- The Display & Sizing classes join `cssClass`, and the element's own style is the key `style`, written only when there is one (`_pg_variant_attr_marker($props, $sizing)`, `_sdVariantAttrOwnCfg()`, #22480). Each attribute's wrapper carries both; the canvas's element around them stays bare (`_sdLookInMarkup()`).

## What stops the next missing type?
- `tests/designer_content_types_rendered_test.php` lists the designer's content types, the components with a `toHTML()` and the node types from `style_designer.src.js` and fails on one without a `case` in `designer.php`. Only `variant_attr` was missing. A component without `toHTML()` becomes ordinary elements when it is dropped.

Related: docs/memory/designer/catalog-detail-variant-price-blocks.md, docs/memory/designer/product-option-names.md
