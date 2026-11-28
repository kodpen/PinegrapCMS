---
name: daily-work-drawing
description: The sheet of five everyday jobs in the panel (ship an order, tell the customer, answer a form, add stock, write a post; 2026-11-28): where each stops today, the proposal, what is not decided
---

## Where is it?
- `ui/daily-work-drawing/daily-work.html`: boards A to C on the look's tokens; `?theme=dark`, `?f=<letter>` for one board, `?j=<1-5>` for one job alone, today beside proposed. `daily-work-light.jpg` and `daily-work-dark.jpg` are the whole sheet.
- Board B is a proposal. Nothing on it is decided or planned until the owner answers; his answers go to `workflow/decisions-made-product-<n>.md`.

## Where does each job stop today? (board A, read from the code on 2026-11-28)
1. An order to ship: All Orders has "Mark Shipped Selected" (`edit_orders.php`, `pg_shipping_bulk_mark_recipient()`); View Order's shipment card has only Ship Date, Delivery Date, Tracking Numbers and the quantities, and Save goes to All Orders.
2. The customer is told: the shipping e-mail is the `order_shipped` automatic e-mail (`update_order.php`), sent only when an enabled e-mail campaign profile has that action. The English starter has none; the Turkish one has "Kargo Yola Çıktı" not enabled. The confirmation of "Mark Shipped Selected" promises the e-mail all the same.
3. A form to answer: the dashboard row's "Reply" opens the last 24 hours' submissions; `edit_submitted_form.php` has no reply and no link to the conversation a design template's contact form opens on the site.
4. A product out of stock: the dashboard's "Add stock" opens `view_products.php?filter=out_of_stock_products`, the one view without the Inventory Quantity column (`pg_product_list_column_codes()`); for products running low it opens `view_products.php` as last filtered. "Quick edit" is an icon button.
5. A blog post: a post is a record of a custom form (Forms › "Add Form", then "Select the Custom Form"). The dashboard shortcut "Write a post" opens `add_page.php`.

## What does board B propose?
1. "Mark as shipped" on the shipment card: what the bulk action writes, for one order, with the tracking numbers typed; the order stays open. Save and every field stay (`commerce/order-screen-redraw-rules.md`).
2. Under that button and in the bulk confirmation, a line saying whether the customer gets the e-mail, with "Set it up" where none is enabled; both starters begin with an enabled "Order Shipped" e-mail.
3. "Reply" on a submission: e-mails the person who wrote, the reply kept under the submission, a pill "Answered" in the list, the dashboard's "Reply" opening what is not answered. Where the reply is kept is not chosen; a new column is asked first.
4. The out-of-stock view gains Inventory Quantity and opens with quick edit on; "Running low" becomes a view of Products.
5. "Write a post" opens the blog's form already chosen, under the form's name; not offered where a site has no blog form. Which form counts as the blog's is for the plan.

## What does board C show?
- The built "Next up" card (`includes/dashboard/v2/cards/queue.php`) and where each row's button leads today and with board B.
- Question 6: "Next up" is a card of the new dashboard, which is off for each person by default (`ui/dashboard-v2-overview.md`); only the installing administrator starts on it (owner 2026-11-28, the first day's decisions). Proposed: on a new installation every person starts on it.

## What is not covered, or not verified?
- Pages: a visual page opens in the designer, another in Edit Page; editing classic content on the site was not read through.
- An agency's day across several sites: deferred by the owner (`workflow/decisions-made-product-58.md`).
- Label drift met on the way (Canceled / Cancelled, Add / Create / New page, Forms / Submitted Forms) is not drawn.
- The sample names, counts and prices are made up.

Related: docs/memory/commerce/shipping-today.md, docs/memory/ui/dashboard-v2-overview.md, docs/memory/plans/main-menu-counts-active.md
