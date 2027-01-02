---
name: legacy-converted-calendar-order-form
description: A converted calendar page prints the classic calendar (section classic_calendar), a converted order form the classic columns, price heading and payment schedule; what was measured, what still differs
module: widgets_calendar, widgets_order_form, layout_convert
---

## What does a converted calendar page draw?
- The classic calendar whole: picker, previous and next links, month table, week, the phone's list, the upcoming list, all by `get_calendar()`. The widget's layout is one box bound to the section `classic_calendar` (`pg_sw_classic_calendar_tree()`), which the page type's facts hand to the move and to "Convert to design elements" alike (`pg_layout_widget_tree_seed()`, key `layout`, which takes the starter's place).
- The renderer calls the classic page's own function (`get_calendar_view_screen_content()`) with the widget's calendars and settings. The visitor's calendar, view and date are kept in the session as on the classic page; a phone opens on the week.
- A layout that holds the box and no other bound element reads the events once (`pg_sw_classic_calendar_drawn()` `alone`).
- Without the section a widget draws as before. On the canvas the box has a label, not a sample. In its Section binding panel "Convert to design elements" puts the starter layout in its place, which looks different.

## What does a converted order form draw?
- The page's own layout file or the stock layout (`includes/templates/order_form.php`, `pg_layout_type_stock_code()`), never the starter: what each piece becomes is in [[layout-type-converter-order-form]].
- It stands in the classic box `software_order_form` (`pg_page_type_box()`): themes space its check boxes by it.
- The drop-down layout's box for a donation's amount stands above the first submit button after the pick list when no button is named `submit_add`, as on the classic page.

## What was measured? (2027-01-02)
- Both starting sites, 1,440 and 390 px, signed out and signed in as a site user, folders opened, every outside address closed and the CDN setting off: 8 calendar pages and 10 order forms a site.
- Content: a day with several events, one over twelve days, a weekly one with places, a whole-day one, an unpublished one; the month before and after, the week, one calendar chosen; products with and without a picture, a schedule, donations, the drop-down layout; one English form on the stock layout.
- Every page within the limit of [[legacy-types-measured]] (at most 1,200 pixels, the CAPTCHA question in the footer) but the one below.
- The same choices on both forms leave the same cart lines; a refused number of payments comes back with the same message and the typed values.

## What still differs?
- The Turkish page `members-access`: the text beside the form moves by some pixels, which is the page content's own move (LT13), not the form.
- An order form of the layout type "system" (the markup of `get_order_form.php`, no template) is built from the stock template and was not measured; no starting site has one.

Tests: `tests/calendar_widget_open_slots_test.php`, `tests/layout_convert_test.php`.

Related: docs/memory/designer/legacy-types-causes.md, docs/memory/designer/widget-lists-calendar.md, docs/memory/designer/order-form-widget.md
