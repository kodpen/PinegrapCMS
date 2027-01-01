---
name: order-cancel-overview
description: Start file for the order-cancel-* files: the one cancel path, what each step of a cancel does to the order and what a restore gives again, and which file holds it
---

## Where does a cancel start?
- One path, `process_order_cancellation()`, for the order screen, the list, the customer, the API, the Workspace, the marketplaces and the unpaid transfer job: `order-cancellation-flow.md`; its settings: `order-cancellation-config.md`.
- Who is refused because the parcel left (the customer, never staff): `order-cancel-shipping-gate.md`.
- What staff read before they confirm: `order-cancel-box-effects.md`; what the box, the notice and the e-mail say of gift cards and store credit: `order-cancel-card-parts.md`.

## What does each step do, and what does a restore give again?
- The gift cards it issued, those that paid it: `order-cancel-gift-cards.md`; their waiting e-mail: `order-cancel-gift-card-email.md`.
- The one-use key code it used: `order-cancel-key-code.md`.
- Reward points, taken and given back by the record on the order: `order-cancel-points.md`.
- Affiliate commissions and commission profiles: `order-cancel-commissions.md`.
- Private folder access: `order-cancel-folder-access.md`. Membership days: `order-cancel-membership-days.md`. A refunded return takes both back for its units. Units whose refund waits for an answer: `order-cancel-access-ends.md`.
- The stock, by the box's switch: `order-cancel-stock.md`.
- The subscriptions the order started, by the box's switch; a restore does not start them again: `order-cancel-subscriptions.md`.
- The payment: `order-cancel-refunded-payment.md`; a deposit: `order-cancel-deposit-owed.md`.
- The restore itself, and when it is refused: `order-restore.md`.

## What was hunted?
- `order-cancel-hunt.md`.
