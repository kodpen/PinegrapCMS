---
name: food-bank-winter-hunt
description: Bug hunt of a food bank's winter (2026-12-25): goods given and handed on at no price, partner orders, volunteer shifts, gifts of money and their papers; what was fixed, read clean and left
module: stock_pickup, privacy, volunteer_board, volunteer_messages, returns
---

## What was walked?
- On a sandbox, Charity starter: goods bought in at 0, partners ordering at 0 and collecting at a pickup point, one taking less and one not coming, papers of a 0 order, a gift given twice and paid back, a giver's data exported and erased, shifts called, reminded and removed.

## What was fixed?
- Erasing a person who has an order stopped with "Query failed.": `pg_privacy_erase_scope()` used an undefined variable for the orders' condition. `pg_privacy_erase_named_orders_where()` gives it to both places.
- Goods at no price could not be ordered for pickup without a paid line beside them. `pg_stock_pickup_free_lines_alone()` lets them through where the recipient collects; the cart screen does not warn while a pickup point can still be chosen.
- Removing a shift said "Volunteers told: 4." when only two had an e-mail address. The count is of those written to; the confirm and a warning name the others.
- A shift call counted and marked as called the volunteers no channel reaches, who then were never asked. It picks only those a channel reaches.
- A return of goods that cost nothing showed "Refund due by" and would ring the overdue reminder: nothing falls due where the order took no money.

## What read clean?
- A purchase invoice at 0 brings the stock in at no cost; a product's maximum quantity lowers the cart with a sentence; the checkout says no payment is required; invoice, delivery note and packing slip of a 0 order; an order cancelled for a partner who did not come puts its stock back.
- A pickup order's return: 4 fit into the warehouse, 1 with its reason into a location closed to sale. Spoilt goods move there from the product screen too, so a write-off keeps its reason.
- Who got a product: the Orders list's product filter. Gifts: no delivery note, marked paid, cancelled with "Refund Pending", then marked refunded; the export counts both orders; after an erasure the orders keep total and payment date without the person.
- Two contacts for one guest who gives twice are by design (`guest-becomes-member-hunt.md`).

## What does Pinegrap not do for a food bank?
- No lots or best-before dates for stock, so a recall is by product, not by lot, and nothing says what ends soonest.
- No share per week for a partner: only a smallest and largest quantity per order.
- No report in kilos, no message to one shift beyond the call and the day-before reminder, no yearly tax receipt per giver (the Order Report by Billing Email has the total).

## What was left?
- Goods at no price sent by a delivery method are refused without a paid line beside them unless the shop turned on "Free products can be ordered on their own" (`free-product-ordered-alone.md`).
- Not walked: a real card, so a monthly gift whose card ends; a company's gift with its invoice (`company-gifts-hunt.md`); a partner's disabled sign-in (`core/rights-changed-while-signed-in-hunt.md`).

Related: docs/memory/commerce/winter-appeal-hunt.md, docs/memory/commerce/supporter-gives-hunt.md, docs/memory/core/volunteer-overview.md
