---
name: api-storefront-trial-application
description: tools/storefront_trial_app.php, a small shop front on another host that pays a storefront API order with Stripe's own card fields in test mode; what to set first, how it is started, the four walks of a round and what to look at after each
---

## What is it?
- One PHP file for PHP's own server, on any computer with PHP 7.1 or later. It makes a cart, fills in the checkout, builds Stripe's card fields in the browser from the answer of `payment-intent`, and confirms from its server side. What a round is for: [[api-storefront-payment-services]].
- Each cart's page lists every call with its status, and a refusal's code, message, field and request id. It never reads a card number and prefills none.

## What has to be set on the shop first?
- `api_storefront_payment_services()` names `stripe` in the code the shop runs; otherwise the page says that no card is offered.
- On the shop's Stripe page: Stripe's test keys, the webhook's signing secret, and in Stripe the destination with the shop's address. Stripe is the shop's card gateway.
- In Application Access: a server application with "Storefront catalogue" on Read, "Storefront cart" and "Storefront checkout" on Write, "Orders" on Read (shows the payment id), and the application's host under "Return addresses after a payment".

## How is it started?
- It listens on 127.0.0.1:8090 (`--listen=` changes it). The return address has to be https, so a tunnel or a proxy with https stands in front, and passes the public Host on unchanged.
- `STOREFRONT_API` (the API's address), `STOREFRONT_KEY`, `STOREFRONT_SECRET` and `STOREFRONT_ADDRESS` (the public https address) are set in the environment, then `php tools/storefront_trial_app.php`. A request for another host gets 421.
- The key stays in the environment. The carts' tokens are kept in the temporary folder `storefront-trial-<user>`, for that browser's visit.

## Which are the four walks?
- Test cards are on Stripe's testing page. A round is all four, on the version that is to ship.
- **Plain card:** the order is placed at once. "Send the same confirm again" has to show the same order.
- **3-D Secure card:** "Go to the bank's page", approve, and the browser comes back to the cart's page here, which shows the order placed. Once more with a refusal at the bank: the cart is open again.
- **Refused card, then a good one** in the same cart: first 402 `payment_declined`, then the order.
- **A buyer who does not come back:** a 3-D Secure card and "Pay without coming back". The bank's page is in a frame that cannot open the shop, so only Stripe's message can place the order. Closing the bank's tab after approving is no such walk: the browser may have gone back already.

## What is looked at after each?
- The cart's page ("Look again"): order number, state, amount, payment id. 409 `cart_being_paid` is a payment not settled yet; in the last walk it turns to the order when the message has come.
- In the panel: one order for the cart, with the same amount and payment id. In Stripe's test dashboard: one payment of that amount for the order.
- After a refusal: no order number, nothing taken in Stripe, and the cart can be paid.
- The Site Log has the lines of the payment and no failure; the server's PHP error log has no new line.

## How was it tried?
- On a sandbox with a stand-in for Stripe, all four walks, a repeated confirm, a refusal at the bank and a shipped order (2026-12-29). Stripe's real script and pages were not reached: the page's Content-Security-Policy meets them first in a real round.

Related: [[api-storefront-card-fields]], [[api-storefront-confirm]], [[payment-driver-stripe]].
