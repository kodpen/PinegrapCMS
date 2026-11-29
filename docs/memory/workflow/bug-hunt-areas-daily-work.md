---
name: bug-hunt-areas-daily-work
description: The code hunt of the daily-work area (DW1 to DW3, 2026-11-29, bug-hunt-areas-10): "Mark as shipped", the "Running low" view, the blog form; what was found and read clean
---

## Which area was it?
- `daily-work` of `bug-hunt-areas-10.md`: "Mark as shipped" and `pg_order_shipped_mail_ready()` (`includes/fn/order_ship_mark.php`, `view_order.php`, `view_orders.php`, `edit_orders.php`), the "Running low" view (`includes/fn/product_list.php`, `view_products.php`), `includes/fn/blog_form.php`. Read in code against `commerce/order-mark-shipped.md`, `ui/product-list-stock-views.md`, `ui/write-a-post-blog-form.md`; the screens had been opened by `screen-order-shipment` and `screen-product-stock`.

## What was found and fixed?
- A link naming a product view drew Variant Sets once they had been opened in the session: the dashboard's "Add stock", the main menu's "All Products" and "Out of stock". `pg_product_list_screen_mode()`; details in `ui/product-list-stock-views.md`.

## What was read clean?
- The mark: the request matches the bulk action's, the read-again refusal, the liveform kept on failure and dropped on success, the hidden first submit button, the e-mail line's address (contact, else billing, as `create_auto_email_campaigns()` picks it), the marketplace and `flow` silences, the three bulk confirmations.
- `pg_order_shipped_mail_profile_sends()` keeps `create_auto_email_campaigns()`'s own filter (enabled, item 0, plain text or a page row left).
- Running low: one condition for the view and the dashboard (`pg_product_low_stock_where()`), both leaving the Recycle Bin out; the filter count, the description's number, the sort default and the view switch.
- The blog form: the recorded `blog_new` page, the BLOG fallback, the gate against `validate_forms_access()` and `check_edit_access()` of `add_submitted_form.php`, the heading escaped once.

Related: docs/memory/workflow/bug-hunt-areas-10.md, docs/memory/workflow/bug-hunt-areas-screen-order-shipment.md, docs/memory/workflow/bug-hunt-areas-screen-product-stock.md
