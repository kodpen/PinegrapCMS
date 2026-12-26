---
name: free-product-ordered-alone
description: The setting "Free products can be ordered on their own": which 0 priced line may ship with no paid line, which stays refused, and what a payment service gets for a delivery alone
module: ecommerce
---

## When may a free product be ordered on its own?
- Only where the shop turned on "Free products can be ordered on their own" (E-Commerce settings, Store, Products) and the product's own price (`products.price`) is 0. The switch is the `config_text` row `ecommerce_free_products_alone`, `'1'` on, no row off; off at first, so a running shop refuses as before (#20551, PR #20643).
- Two free products together, or each to its own recipient, go too. A variant is a product with a price of its own.

## What stays refused, switch on or off?
- An offer's gift (`added_by_offer`), also one whose own price is 0 and one beside a free product (`offer-gift-lines.md`).
- A product with a price that an offer, a customer's price list or a market's price took to 0, and a deleted product's line.
- A donation with no amount typed. With an amount, or with a paid option, the line has a price and is a paid line.
- A coupon on a product that is free anyway changes nothing: it may go.

## Which function answers, and for which doors?
- `pg_cart_free_lines_alone()` reads the lines and the switch (`pg_free_products_alone_on()`), `pg_free_lines_alone($lines, $own_free_alone)` decides. The cart and the submit both ask it, with the same sentence.
- Staff's Create Order and the API's `POST /orders` write lines with no recipient (`ship_to_id` 0), so nothing is shipped and the rule never held them. A cart quote or a reorder ends in the same cart and checkout.
- Stock, the limit per order and the country rules are asked elsewhere and hold as for a paid product.

## What is paid?
- The delivery method's price, as for any order. Where that is 0 too the order completes with no payment (`order-nothing-to-pay-hunt.md`).
- A payment service is then charged for a delivery alone. iyzico refuses a price of 0.00: `pg_payment_iyzico_price()` sends what is to be paid (without an instalment charge) and the basket holds one item, the delivery. PayTR's basket gets the same one row. PayPal Express Checkout and Payments Pro get the total with no item details, as with a gift card.
- Tests: `tests/free_product_ordered_alone_test.php`, `tests/offer_free_piece_alone_test.php`, `tests/payment_iyzico_test.php`. No payment service's sandbox was asked.

Related: docs/memory/commerce/offer-gift-lines.md, docs/memory/commerce/food-bank-winter-hunt.md, docs/memory/commerce/payment-iyzico-basket.md
