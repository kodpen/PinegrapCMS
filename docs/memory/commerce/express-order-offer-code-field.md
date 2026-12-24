---
name: express-order-offer-code-field
description: Express Order widget: the default layout's Special Offer Code field had no field style and made a phone page scroll sideways (#18348); the box shows the order's code and an untouched one takes none off (#19629); which boxes of the page start filled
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

## Does the box show the code the order holds? (#19629)
- Yes. `_eo_prefill_billing_fields()` puts `orders.special_offer_code` into the form until the buyer's first submit; after that what they typed or emptied stands.
- Before, it was drawn empty beside a code of the order, and the purchase button read the empty box as a code taken off (`express-order-code-with-purchase.md`): the page came back at the full price.

## How is a box the buyer emptied told from one nobody touched?
- The widget posts `special_offer_code_drawn`: the order's code when the page was drawn, '' when the design has no box the server fills. `pg_express_order_code_untouched()` (pure): a box that comes back equal to it is set aside before anything reads it, so a code taken in another tab stays and a design's own empty box clears nothing.
- The classic page sends no such field and is read as before.

## Which boxes of the page start with what the order holds?
- Filled: billing address, custom fields, PO number, referral source, tick boxes, offer code, each recipient's address, arrival date and shipping method.
- Empty on purpose: the gift card code (applied cards are listed), card data, the payment method. Identity or tax number and tax office come from the member's contact; the order has no column for them.
- The order note is stored only where `orders.notes` exists, a column no migration adds; its box starts empty.

Related: docs/memory/commerce/express-order-quantity-box-width.md, docs/memory/designer/system-widget-change-checklist.md
