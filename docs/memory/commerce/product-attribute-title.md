---
name: product-attribute-title
description: An attribute's shown title (the label, or the name without one) and its "Title: option" line come from includes/fn/product_attributes.php; which readers call it, what printed nothing before (#12987)
module: product_attributes
---

## Which title is an attribute shown by?
- `pg_product_attribute_title($label, $name)` (`includes/fn/product_attributes.php`): the trimmed label, or the name when the label is empty or spaces only. Label stays optional. A closing colon stays ("Color:"), as the old catalogue layouts print the label before the pick list.
- Every reader that prints an attribute calls it: the catalogue detail page (`get_catalog_detail.php`, both branches, into `$attribute['label']` so layouts stay as they are), the designer catalogue widgets, the attributes list widget, product feeds, the AI facts, the Workspace AI and its variant set change card, translation extraction (the text offered is the title the page shows), Duplicate Products. The API gives the stored label.
- The attributes list's Label column says [No Label] for a label of spaces only.
- "Title: option" is `pg_product_attribute_choice_text()`: it cuts the title's closing colon and spaces, so "Color:" prints "Color: Green". The packing list, the pick list and the AI facts use it.
- Alone, without its colon (a view's switch, a range, a tick, a chip): `pg_product_attribute_title_alone()`. It translates the stored title first and cuts after, as Translations holds "Color:" and knows no "Color". The parts of a joined "Title: option" are translated one by one for the same reason.
- Before #12987 the catalogue detail page's pick list heading, the packing list (": S") and the pick list printed nothing for an attribute without a label, and the pick list printed "Color:: Green".

Related: docs/memory/commerce/products-variant-model.md, docs/memory/commerce/pick-pack-waves.md
