---
name: express-order-offer-code-field
description: Express Order widget: the default layout's Special Offer Code field had no field style and made a phone page scroll sideways (#18348); which saved layouts held it, what is repaired when drawn
module: widgets_express_order
---

## Why was the Special Offer Code field a bare box?
- In `_eo_default_designer_tree()` the fourth argument of `$input` is the CSS class. The offer code call passed `false` there (meant as "not required"), so the default `form-control` was lost. The designer's twin, `input()` in `_buildExpressOrderStarterTree()`, has no class argument and was right.
- Without `form-control` the field keeps the browser's own width: 381 px at a 24 px text size, so a 390 px page scrolled sideways by 52 px.
- It was the only such call: `$input` has two others, both with a class, and the other widgets' default trees name their class beside the tag (checked for #18348). `tests/express_order_offer_code_field_test.php` refuses a field without a field class in the checkout's default tree.

## Which sites had it?
- The PHP tree is only what the "Load the Default Layout" button puts in place (`eo_default_tree`); it is then saved with the widget. A widget dropped from the palette starts from the designer's own tree and never had the fault.

## What does a layout saved earlier get?
- `_eo_apply_field_bindings()` gives the field `form-control` as the page is drawn when its saved class is the boolean `false`, which only that default layout wrote. The saved tree is not changed, so the editor's canvas shows the bare field until a class is typed or the default layout is loaded again.
- A class the layout sets, or one emptied by hand (a string), stays as it is.

Related: docs/memory/commerce/express-order-quantity-box-width.md, docs/memory/designer/system-widget-change-checklist.md
