---
name: decisions-made-product-345
description: Decisions made, product part 345 (2026-12-25, architect), rules only: a scheduled campaign's sender, an unproven account's address, a shared mobile number, a cart under a payment, a reply's readers
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-344.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## Whose right does a scheduled campaign ask when it is sent? (architect, 2026-12-25)
- The right of the person who scheduled it, as New Campaign asks it, for every scheduled campaign. Gone, or the account closed: nothing is sent, the campaign is held, and Edit Campaign, the campaigns list and the Site Log say why; who manages campaigns is told once.
- A held campaign is never sent late by itself; somebody with the right sends it or schedules it again.

## When does an account speak for its e-mail address? (architect, 2026-12-25)
- Only once the address is proven (`pg_proven_email_address()`); accounts from before the upgrade count as proven.
- A privacy request from My Account goes on at once only then; else it takes the visitor's path with the mailed link. The link pressed proves the request, never the account (`core/account-email-proven-reset-link.md`).
- An incoming support mail is tied to an account only when its address is proven; the contact is tied as before. Conversations tied earlier are listed in My Account only while the address is proven.

## When is a mobile number shared? (architect, 2026-12-25)
- When a living contact with another name also carries it. A personal data request then asks, with the count, whether the records that carry only the number belong to it; the tick starts unticked, and the other people are not listed.

## Whose is a cart while it is being paid for? (architect, 2026-12-25)
- An order whose payment has started keeps its customer and its billing details. Every door that could change them asks the payment service first: the cart link, the cart that comes back by itself, a sign-in in the same browser.
- Taken: completed for its own customer. Refused, cancelled or run out: the door opens as before. Open, or no answer: nothing on the row changes and the page says the cart is being paid for.
- The 30 minutes after which the checkout settles an old payment hold only for one not begun or left; a payment waiting for the buyer's money (a voucher, a transfer) is never ended by the clock.
- It fills what the owner's rule of 2026-11-24 leaves open (`commerce/cart-link-order-owner.md`).

## Who reads a reply typed on a submission's card? (architect, 2026-12-25)
- Whoever may read the support request's channel, as the reply is written into the request; the card shows a reader without the channel only the request's number, state and the time of the last answer.
