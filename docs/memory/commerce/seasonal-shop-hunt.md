---
name: seasonal-shop-hunt
description: Bug hunt of a shop that is closed all winter (2026-12-25, PR #20701): what rings while it sleeps, its figures, the last orders' mails, the reopening; fixed, read clean, left
module: sales_watch, report_view, product_list, reviews
---

## What was walked?
- An ice-cream maker's year on a sandbox with its clock moved from September to May: two seasons of orders (1 May to 30 September), six tubs with tracked stock, all taken off sale on 1 October, the general job run once a week through the winter, everything back on sale in May with stock counted from nothing.

## What was fixed?
- Sales watch told "0 orders" every day for four weeks after the closing: once now, with the reason (`sales-watch-flow.md`).
- Stock Planning raised its order again in the season's last days: last year's coming weeks sold under 10 units, so the factor went from 0.5 back to 1. For the five tubs it asked for 394 to 514 pieces on the day of the closing, now 177 to 237 (`erp/erp-stock-plan-season-end.md`).
- "Out of stock" and "Running low" (menu, dashboards, greeting, products list) counted goods off sale all winter (`ui/product-list-stock-views.md`).
- The line of the order and visitor reports left out the months without a sale (`ui/report-line-empty-days.md`).
- A review request that came due after the closing went out with links to a page that sells nothing and takes no review (`product-review-request-left-out.md`).
- The starter shop's words for an empty product group were misspelled ("product proup"); sites that exist keep their own layout.

## What read clean (tried)?
- Closed: the shop's group page, the product's address (410, "This product is not on sale at the moment."), the site search, the feed (0 products, no error); back on sale each is as before.
- The general job over seven months: no other alert about the shop.
- "Notify me" requests of autumn: nothing goes out while the goods are on sale with no stock; one mail for each request once stock is counted, none on the next runs.
- Customers Report by month, the ERP's Profit and loss by month: the empty months stand at zero.
- Appointments: seven months of days off, a storm day and special hours on one day; a day in June is offered in January when Booking horizon reaches it (60 days at first, 730 at most). A closed month says "No day is free in this month."

## What read clean (in the code)?
- An account switched off and on again keeps its rights, groups and Workspace channels; the channels it owned have passed on (`workspace/channel-gone-person.md`).
- "Time to reorder" names only products that can be bought.
- No opening hours are written anywhere in the structured data.

## What was left?
- Issue that needs a decision: #20703 (customers of a closed shop all become Lost). Stock Planning just after the opening (#20704): `erp/erp-stock-plan-season-opening.md`.
- Offers run by whole days: no offer starts at 10:00. No price has a day it starts to hold.
- Not walked: a payment, a real mail, a marketplace, gift card orders in winter (`ski-resort-winter-hunt.md`), ERP documents, a new size, the newsletter, accounts switched off and on in the browser.

Tests: `tests/seasonal_shop_hunt_test.php`, `tests/review_request_left_out_test.php`, `tests/product_out_of_stock_menu_test.php`.

Related: docs/memory/commerce/product-off-sale-hunt.md, docs/memory/commerce/back-in-stock-hunt.md, docs/memory/platform/site-left-alone-hunt.md
