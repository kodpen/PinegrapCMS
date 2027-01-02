---
name: converted-page-type-settings
description: A page converted to design elements keeps its page type's settings; a page with a setting its widget cannot hold is not converted and stays classic; the flag of the checkout's two tax boxes
module: layouts
---

## What happens to a page type's settings when the page is converted?
- The converted page keeps them. Each setting that decides who may see, edit, send or do something goes one of three ways; one that goes none of them is a fault.
- Carried: into the widget's config (`pg_layout_widget_seed()`) or its layout (`pg_layout_widget_tree_seed()`, editor twin `_sdClassicTreeSeed()`).
- Read from the page's type row, which stays: by the checkout and form widgets and the handlers they post to.
- Held: `pg_layout_widget_held()` names it, and the move leaves the page classic, whatever kinds are on the measured list.
- Counted on the 16 classic types that have such settings: 52, of them 20 carried, 20 read from the row, 12 held. On the starting site 17 pages hold a setting, all form lists (browse, advanced search, header, sort); no record page.
- A new setting of a classic type gets one of the three and a line in `tests/converted_page_settings_test.php`.

## And in the editor?
- "Convert to design elements" and "Put a widget beside it" carry the same settings.
- Architect (2027-01-01): a setting whose loss would let more people see or do something refuses both (`pg_layout_held_refused()`, a toast says which). Any other is named in the confirm ("The page loses it.") and the designer decides.

## When are Tax number and Tax Office drawn?
- When the classic page draws them: the layout's `pg_vat_tax_boxes_offered()` becomes the flag `asks_tax_number` of the Billing Information and Express Order widgets, answered on every request by the store's country (Turkey, the EU).

Related: docs/memory/designer/layout-type-converter.md, docs/memory/designer/legacy-types-step.md, docs/memory/designer/layout-widget-offer.md
