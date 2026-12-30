---
name: api-storefront-trial-application
description: tools/storefront_trial_app.php, a shop front on another host that pays a storefront API order with Stripe's card fields in test mode; its setup, its start and a round's four walks
---

## What is it?
- One PHP file for PHP's own server, on any computer with PHP 7.1 or later. It makes a cart, fills in the checkout, builds Stripe's card fields in the browser from the answer of `payment-intent`, and confirms from its server side. Why a round: [[api-storefront-payment-services]].
- Each cart's page lists every call with its status, and a refusal's code, message, field and request id.

## What has to be set on the shop first?
- `api_storefront_payment_services()` names `stripe` in the shop's code. Today it names none, and the page says that no card is offered.
- On the shop's Stripe page: Stripe's test keys, the webhook's signing secret, and in Stripe the destination with the shop's address. Stripe is the shop's card gateway.
- In Application Access: a server application with "Storefront catalogue" on Read, "Storefront cart" and "Storefront checkout" on Write, "Orders" on Read (shows the payment id), and the application's host under "Return addresses after a payment".
- A product that is no gift card and needs no shipping; its id is typed on the first page.

## How is it started?
- It listens on 127.0.0.1:8090 (`--listen=` changes it). The return address has to be https, so an https tunnel or proxy in front passes the public Host on unchanged.
- `STOREFRONT_API` (the API's address), `STOREFRONT_KEY`, `STOREFRONT_SECRET`, `STOREFRONT_ADDRESS` (the public https address) and `STOREFRONT_PASSWORD` (16 characters or more) are set in the environment, then `php tools/storefront_trial_app.php`; with `--check` it only names what is missing or malformed, never a value, and ends with 0 or 1. A request for another host gets 421.
- The password is typed once at `/enter`; every other address answers 404 until then. Five tries a minute are taken, from everybody together, so a stranger can make the tester wait. Another password ends the open visits.
- With no public name: a test key of the API Documentation screen and `STOREFRONT_ADDRESS=http://localhost:8090` (not 127.0.0.1). The key lives 15 minutes and is replaced by the next one ([[api-storefront-return-hosts]]).
- Key and password stay in the environment. The carts' tokens are kept in the temporary folder `storefront-trial-<user>`, for that browser's visit.

## Which are the four walks?
- Test cards are on Stripe's testing page. A round is all four, on the version that is to ship.
- **Plain card:** the order is placed at once. "Send the same confirm again" has to show the same order.
- **3-D Secure card:** "Go to the bank's page", approve, and the browser comes back to the cart's page here, which shows the order placed. Refuse at the bank too: the cart is open again.
- **Refused card, then a good one** in the same cart: first 402 `payment_declined`, then the order.
- **A buyer who does not come back:** a 3-D Secure card and "Pay without coming back". The bank's page is in a frame that cannot open the shop, so only Stripe's message can place the order.

## What is looked at after each?
- The cart's page ("Look again"): order number, state, amount, payment id. 409 `cart_being_paid` is a payment not settled yet; in the last walk it turns to the order when the message has come.
- In the panel: one order for the cart, with the same amount and payment id. In Stripe's test dashboard: one payment of that amount for the order.
- After a refusal: nothing taken in Stripe. The Site Log has no failure, the PHP error log no new line.

## How was it tried?
- On a sandbox with a stand-in for Stripe, all four walks, a repeated confirm, a refusal at the bank and a shipped order; the walks also with a test key on localhost (2026-12-30). Stripe's real script and pages were not reached: the page's Content-Security-Policy meets them first in a real round.

Related: [[api-storefront-card-fields]], [[api-storefront-confirm]], [[payment-driver-stripe]].
