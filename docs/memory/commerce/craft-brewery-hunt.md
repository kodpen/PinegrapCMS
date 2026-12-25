---
name: craft-brewery-hunt
description: Bug hunt of a craft brewery's month (2026-12-25, #20582): bottles, a deposit, a small batch, the club, gift cards, bars on account, kegs brought back; fixed, read clean, left
module: cart_product_changes, widgets_order_told, order_paid_mail
---

## Which story was walked?
- A brewery opened from the Craft Brewery template sells online, at the till and to bars on account, on a sandbox. Walked: a deposit as a required product, a batch limited to two, a dry area, club terms and gift cards paid later, bars with agreed prices and a credit limit, keg deposits returned.

## What was fixed?
- The notice that a required product was added or is missing named item codes on the designed checkout; it names the products as the shopper sees them (`pg_required_product_notice()`).
- A required product joined the cart for a second recipient, "myself", beside the line's own; it goes to that line's recipient (`pg_required_product_add()`).
- The order page and its e-mail named only the first of several products that wait for the payment; each has its own line (`pg_order_view_told_waiting()`).
- The e-mail that a payment arrived did not name the member number, and the receipt before it could not: a guest who paid by transfer never read it by e-mail (`order-paid-mail.md`).
- Craft Brewery template: its gift cards were plain products, taxed and without a code; they are gift card products now.
- Craft Brewery template: its texts said that signing in with the buyer's address opens the members' area; they name the account or the member number.

## How does a shop charge a deposit today?
- An untaxed product set as "Required product" of the beer: the checkout adds one piece, whatever the quantity. An order for several bottles needs its deposit quantity raised by the buyer.
- The deposit takes part in a general discount of an account unless that account has its own price for it; an agreed price keeps it whole. An order discount spares donations only (`decisions-made-product-307.md`).
- Kegs brought back: Record a Return of the deposit line; the return invoice has no tax and lowers the bar's balance. A site order offers the line there only when the deposit is a shippable product.

## What read clean?
- The added deposit counts toward the credit limit: an order it took over the limit was refused.
- A quantity over the batch's limit is lowered with a notice; a buyer in an area the beer is not sent to is refused in words.
- A sale to a bar paid later, its agreed prices and invoice; Payment Received opens club days, tasting tickets and gift cards.
- A guest's member number at the membership entrance: the link by e-mail, the password, the members' area.

## What was left?
- Create Order sells a product without the one it requires: issue #20598, a decision.
- The same words about the members' pages in the Gym, Coworking and Sports Club templates, and the Music template's gift cards: issue #20599.
- Not walked: the happy hour price, a table's open bill, the till without a network, the tour's two prices, a broken bottle, a bar with two addresses, a price that changes with the tax, what each beer earned, the sour batch.
- Not in the product, wishes: a deposit for each piece, a mixed crate the buyer fills, a box every second month, litres by strength for the excise return, a batch number and best-before date.
