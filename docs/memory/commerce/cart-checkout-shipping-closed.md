---
name: cart-checkout-shipping-closed
description: Checkout in the cart, classic and designed, tells the buyer on the shipping step which arrival day or shipping method closed since it was chosen, by name and per recipient (#20348)
module: cart_restored_shipping
---

## What does the buyer read when a chosen day or method closed before Checkout is pressed?
- Which one it is, by name, and that a new one is to be chosen; the recipient's name when the cart has several. The shipping step opened without a word before (#20348, PR #20423).
- An arrival day the shop named reads "New Year (1/8/2027)", one the buyer typed the date alone; the order preview says it the same way. Names are the ones the buyer chose by; the Code of an arrival date or a method is for the staff and is never read.
- Every closed choice is told at once, on the step of the first recipient to be asked. A choice that holds stays and is not mentioned.

## Which function finds what closed?
- `pg_cart_checkout_shipping_check()` (`includes/fn/cart_restored_shipping.php`) for the classic cart (`shopping_cart.php`), the designed one (`cart_action.php`) and the order preview. The classic cart had a copy that did not look at whether the arrival date is still offered.
- `pg_cart_checkout_shipping_tell()` puts the sentences on the form of the shipping step, or of the express order page when that is the step.
- The sentences are those of the order preview without "your order was not placed": `pg_cart_shipping_change_text($change, false)`.

## When does the designed cart ask?
- Only when the visitor leaves the cart. A coupon or stock notice holds the visitor there; asked before that, the recipient was marked incomplete and the next Checkout had nothing left to tell.

## What is not told?
- A classic cart that goes straight to an express order page is not checked: that page checks its own fields on every submit.
- Pressing Checkout again without choosing anew: the recipient is incomplete by then and the sentence was shown once.

Related: docs/memory/commerce/order-preview-shipping-asked-again.md, docs/memory/commerce/checkout-arrival-date-offered.md
