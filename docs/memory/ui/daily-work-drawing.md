---
name: daily-work-drawing
description: Sheet of five everyday panel jobs (ship an order, tell the customer, answer a form, add stock, write a post; 2026-11-28): where each stopped, what was decided, the file of each job (all built)
---

## Where is it?
- `ui/daily-work-drawing/daily-work.html`: boards A to C on the look's tokens; `?theme=dark`, `?f=<letter>` for one board, `?j=<1-5>` for one job alone, today beside decided. `daily-work-light.jpg` and `daily-work-dark.jpg` are the whole sheet.
- Board B is decided: owner 2026-11-28, polls 264 to 269, `workflow/decisions-made-product-123.md`. Built in DW1 to DW4 (#12335, #12337, #12333, #12380) and the form reply.

## Where did each job stop before? (board A, read from the code on 2026-11-28)
1. An order to ship: All Orders has "Mark Shipped Selected" (`edit_orders.php`, `pg_shipping_bulk_mark_recipient()`); View Order's shipment card has only Ship Date, Delivery Date, Tracking Numbers and the quantities, and Save goes to All Orders.
2. The customer is told: the shipping e-mail is the `order_shipped` automatic e-mail (`update_order.php`), sent only when an enabled e-mail campaign profile has that action. The English starter has none; the Turkish one has "Kargo Yola Çıktı" not enabled. The confirmation of "Mark Shipped Selected" promises the e-mail all the same.
3. A form to answer: the dashboard's "Reply" opens the last 24 hours' submissions; `edit_submitted_form.php` had no reply and no link to a template's site conversation.
4. A product out of stock: the dashboard's "Add stock" opens `view_products.php?filter=out_of_stock_products`, the one view without the Inventory Quantity column (`pg_product_list_column_codes()`); for products running low it opens `view_products.php` as last filtered. "Quick edit" is an icon button.
5. A blog post: a post is a record of a custom form (Forms › "Add Form", then "Select the Custom Form"). The dashboard shortcut "Write a post" opens `add_page.php`.

## What was decided and where is it built? (board B)
1. "Mark as shipped" on the shipment card, for one order, the order staying open; Save and every field stay: `commerce/order-mark-shipped.md` (DW1).
2. A line under it and in the bulk confirmation saying whether the customer gets the e-mail, "Set it up" where none is enabled: the same file. A new installation starts with an enabled "Order Shipped" e-mail (`commerce/new-site-shipping-mail.md`, DW4); an upgraded site gets none.
3. "Reply" on a submission, kept under it: `ui/submitted-form-reply-card.md`; the pill "Answered", the dashboard's "Reply" opening what is not answered: `ui/submitted-forms-answered-filter.md`.
4. Inventory Quantity on the out-of-stock view, "Running low" a view of Products, both opened with quick edit on: `ui/product-list-stock-views.md` (DW2).
5. "Write a post" opens the blog's form under its name, left out with no blog form: `ui/write-a-post-blog-form.md` (DW3).
- "Mark as shipped", "Reply" and "Send reply" are quiet: Save stays each screen's one filled button.

## What does board C show?
- The built "Next up" card (`includes/dashboard/v2/cards/queue.php`) and where each row's button leads today and with board B.
- Poll 269: "Next up" is a card of the new dashboard, then off by default but for the installing administrator (`workflow/decisions-made-product-122.md`). Built: on a new installation every person starts on it (`ui/dashboard-v2-new-site-default.md`); an upgraded site is unchanged.

## What is not covered, or not verified?
- Pages: a visual page opens in the designer, another in Edit Page; editing classic content on the site was not read through.
- An agency's day across several sites: deferred by the owner (`workflow/decisions-made-product-58.md`).
- Label drift (Canceled / Cancelled, Forms / Submitted Forms) is not drawn.
- The sample names, counts and prices are made up.

Related: docs/memory/ui/first-day-drawing.md, docs/memory/commerce/order-mark-shipped.md, docs/memory/ui/product-list-stock-views.md, docs/memory/ui/write-a-post-blog-form.md, docs/memory/ui/submitted-form-reply-card.md
