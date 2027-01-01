---
name: gift-card-overview
description: Start file for the gift-card-* files: what a gift card is, the screens a person sees, the rules that bind it, which file holds each part
---

## What is it?
- A `gift_cards` row: a code, `amount` and `balance` in minor units (INT UNSIGNED), an expiration date (`0000-00-00` never), notes. A card with `user_id` > 0 is store credit (`store-credit-model.md`); Givex cards live at the provider (`givex-gift-card.md`).
- Made by hand (Add Gift Card), by an order of a gift card product (one card per unit, each with a recipient), by the API.

## What does a person see?
- Gift Cards list (`view_gift_cards.php`) and its quick edit of Balance, Expiration Date, Notes: `ui/list-table-quick-edit-gift-cards.md`.
- Add / Edit Gift Card, one shared Gift Card Options card: `ui/gift-card-shared-form.md`; the balance written only over the one the screen opened with: `gift-card-balance-edit.md`; store credit on these screens: `gift-card-screens-store-credit.md`.
- Site Log names a card by its last four characters: `gift-card-code-in-site-log.md`.
- The product screen's Email Gift Card variables: `gift-card-email-variables.md`.
- The product screen's Taxable box for a gift card and the Site health hint: `gift-card-product-tax.md`.

## Which rules bind a gift card on a cart and an order?
- At most 100 units a line: `gift-card-line-quantity-limit.md`.
- A card an order issues is worth the line price in base units at the order's rate: `gift-card-issued-value.md`.
- Every unit needs a recipient with a valid e-mail before the order is charged: `gift-card-recipient-check.md`.
- A Delivery Date in the past is refused, today and blank send at once: `gift-card-delivery-date.md`.
- A card bought in an unpaid order is made and sent when the payment arrives: `gift-card-sent-when-paid.md`.
- An order's card expires validity days after the delivery date or today: `gift-card-order-expiry.md`.
- Credit and plain cards never pay for a gift card line: `gift-card-line-credit-cap.md`.
- What the cards gave an order and what it owes back: `gift-card-part-owed.md`, `order-gift-card-owed.md`; a cancelled order's cards: `order-cancel-gift-cards.md`.
- A sold card in the sales figures: `gift-card-sales-apart.md`.
- Bug hunts of the area: `gift-cards-hunt.md`, `store-money-returns-hunt.md`.
