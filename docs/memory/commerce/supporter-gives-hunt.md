---
name: supporter-gives-hunt
description: Bug hunt of a supporter who gives (2026-12-23): an amount the donation box cannot take, two schedules on one line, a monthly gift and the product's price, a donation at the counter (#18740)
module: donation_amount
---

## What does the donation box do with an amount it cannot take?
- An amount that is no number, is not above zero, or is larger than a line can hold is refused beside the box with its reason, on the order form (list layout), in the cart widget (`cart_action.php`), the old cart page (`shopping_cart.php`) and express order, rows and quick add alike: `pg_donation_amount_refusal()`. Before, "abc" or 0 on the donation page led to an empty payment page.
- The most is 5,000,000,000.00 a line (`pg_donation_amount_max()`, half of what an order holds, `order-largest-total.md`), with what the line already holds; 10,000,000.00 while a column of an order is still a signed INT, which stored 30,000,000 as 21,474,836.47 without an error.
- A blank box on the order form is a product not chosen. In a cart row a blank box, 0 or a negative amount takes the gift out; a text with no figure keeps it and says so (`pg_donation_amount_unreadable()`).

## A second gift of a monthly product with another schedule?
- Refused beside the Frequency box: `add_order_item()` puts it on the line the cart holds, which has one schedule, so 25 monthly and then 10 yearly became 35 yearly. The giver changes it in the cart or places a separate order.
- Compared: period, number of payments, first day (a day that has passed counts as today). `pg_recurring_schedule_clashes()`; any product with a schedule the customer sets and no recipient.

## A monthly gift when the product's price changes?
- It keeps the amount the giver chose: the price notice run leaves donations out (`pg_subscription_price_notice_sql()`), and one already sent is neither charged nor shown (`pg_subscription_price_notice_latest()`). Before, a 25.00 monthly gift of a product priced 10.00 was told and then charged as 10.00.

## A donation at the counter, by POST /orders and by add_to_cart.php?
- With a price it is sold at that price; at the counter a second one is one more unit. Without a price it is refused, there is no amount box (`local_sale_product_refusal()` for the scan, search, cart and API). Before, both were written at 0.
- `add_to_cart.php` writes price × quantity as one unit in the cart's market, as `catalog_detail.php` does.

## What was read clean?
- Typed forms 12,50 and 1.250,00; a guest's gift with honorary answers and its receipt; one-time and monthly in one order; no tax or shipping; the orders list's totals; reorder and quotes (`market-cart-donations.md`).

## What is left?
- An order discount is taken off a donation too (#18750). A gift given back, its ERP documents and the CSV were not walked.
- The donation page sent with every box blank goes on to its next page: the page can be an optional step.

## Tests?
- `tests/donation_amount_test.php`.
