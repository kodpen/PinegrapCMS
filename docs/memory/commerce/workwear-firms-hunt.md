---
name: workwear-firms-hunt
description: Bug hunt of a shop that sells workwear to firms (2026-12-28, #22974): employees who pick a size at the firm's prices, an exchange, a leaver, two firms, one invoice at the month's end
module: return_exchange, variant_set_whole, product_attribute_write
---

## What was walked?
- A month of a workwear shop on a sandbox: one jacket in two colours and four sizes, two firms (one with typed prices and 30 days, one with 10 % off and 45 days), five employees who each sign in and put orders on account, up to the firm's typed invoice.
- Set up: each firm is an ERP account with the prices; each employee has an account of their own that follows it (`price_account_id`) with a credit limit.

## What was fixed?
- Exchange: View Return weighed the size sent out at the list price, so an employee who bought at $80.00 was asked for the difference to $110.00. It now takes the price agreed with the order's account (`commerce/order-return-exchange-wish.md`).
- A variant set saved with an option typed for the first time failed with "The product group could not be created"; the second try worked. The id of the new option is read right after its INSERT, before another query clears it.
- Credit limit: an order on account marked Payment Received but not invoiced went on using the limit (`erp/erp-credit-limit-and-on-account.md`).

## What read clean?
- Prices: a visitor sees the list price, each firm's employee the firm's, on the listing, the product page, the cart and Reorder. A saved cart's link opened by a visitor turns to the list price and says so.
- A sold-out size is refused and stock falls size by size.
- An employee who left: with the account passive or the price link taken off, an open cart goes back to the list price with a notice and "Put it on my account" is gone; a disabled user is signed out of prices and My Account.
- The checkout refuses an order over the limit and says how much is left; two employees of one firm have limits of their own.
- A return of an order not paid yet: 0 is entered, no exchange order is made, the return invoice takes the goods off the account.
- The firm's typed invoice takes the firm's own days as its due date; the aging and the accounts list show the firm and each employee apart.

## What was left?
- One invoice for many orders of one account is #20545. Until then the firm's invoice is typed and its orders are marked "Invoiced outside Pinegrap" by hand; a typed line with a tracked product moves its stock a second time, so the line is typed without a product.
- Employees whose contacts carry the firm's name read the same on "Orders without an Invoice"; the order number tells them apart.
- A return received before the order's invoice does not lower what the order uses of the limit; the invoice and its return invoice do.

Tests: `tests/return_exchange_test.php`, `tests/variant_set_whole_test.php`, `tests/on_account_market_order_test.php`.
