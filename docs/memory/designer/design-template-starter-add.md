---
name: design-template-starter-add
description: A design template adds parts to the editor's starter layout (starter_add): the Online Store's product page shows the product's code and its attributes (#19417); how a new part is added
module: design_template_publish
---

## How does one template change a starter layout?
- A widget with `'tree' => 'starter'` opens with the editor's layout, shared by every template with such a widget. `'starter_add' => array(array('after' => '<token>', 'nodes' => array(…)))` puts nodes right after the first element whose text is bound to that token; a token the layout does not show adds nothing.
- Why not a tree of the template's own: what is put right in the starter would no longer reach it.
- Two twins: `pg_design_template_starter_add()` (`fn/design_template_publish.php`; installer, `pg_design_template_install()`, `fn/feature_pages.php`) and `_swStarterAdd()` (`style_designer.src.js`; opening a template in the Page Design Studio).

## What does the Online Store add? (1.6.2)
- Under the product's name: "Product ID / SKU:" and the code (`__name`), small, wrapping, `dir="ltr"`. Under the text: the list of the product's attributes (`product.attributes`), in a box that goes when the product has none.
- Not on the card and not in the cart (architect, 2026-12-24). A product without a name shows its code as its heading and in the line.
- A site that installed the template before keeps its page; the owner adds both from Bind Data and "Lists in a record".
- The other 35 templates with a product page open with the plain starter (which lists a set's contents since #21217), so they show neither; `tests/design_template_starter_add_test.php` keeps them so until they get the parts too.

## What happens when a visitor picks another variant?
- The code follows (`data-pg-bind`), and the attribute list is redrawn for the variant: [[widget-lists-product]].

Related: docs/memory/designer/design-templates-file-format.md, docs/memory/designer/design-template-store-pages.md
