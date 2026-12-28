---
name: decisions-made-product-363
description: Decisions made, product part 363 (2026-12-25, architect): the door's "Awaiting Payment" mark, the review request, a campaign's rule groups, "the cheapest item", a template form's answers
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-362.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## What does the door say of a ticket whose order is not paid? (architect, 2026-12-25, #20509 and #20534)
- "Awaiting Payment" beside the guest, in the scan's answer, as a CSV column and in the API and MCP reading (`order_awaiting_payment`); no amount and no way of paying. The entry works as before.
- The door reads `pg_order_awaiting_payment()`, the one reading the Orders list uses, never a second one.
- A ticket staff sold at the counter without taking the money is not marked: it is a sale on account, and what is owed stands in the ERP's account. If a shop needs it told, it goes into the one reading for every screen at once.

## When is a customer asked for a review? (architect, 2026-12-25, issues #20579 and #20548)
- Before: the recipe "Thank, then ask for a review" started on the order and asked seven days later, paid and delivered or not.
- Two recipes: "Thank for the order" on the order, "Ask for a review" on `order.delivered` with the wait after it. A shop that started the old recipe keeps it, and its card says what it does.
- What the buyer already reviewed is left out of the request, and an order with nothing left sends none; a subscriber is not asked about the same product with every box.

## Whom does a campaign pick when a rule group is stale? (architect, 2026-12-25, issue #20573)
- Before: the pick read the rules fresh, but the opt-out check at the send asked the group's stored members, up to an hour old; who had just left one list and met the other group's rules was dropped without a word.
- The pick works out the campaign's own rule groups too when they are older than the age `pg_email_campaign_pick_name_refresh()` uses. The check at the send stays, so nobody who left a list is mailed through it.

## Which piece may "the cheapest item" free? (architect, 2026-12-25, issues #20540 and #20541)
- Never a gift card, nor any line that is money in another form (a deposit, a top-up of credit); such a line does not count toward the pieces either, as a donation does not.
- It follows the offer's scope "Recipient", as the screen and the API say; a test holds two recipients in one cart.

## Where does a shipped template form show its answers? (architect, 2026-12-25, #20520)
- Fifteen forms of the design templates asked something that neither the staff e-mail nor the detail screen showed. Every answer now stands on the signed-in detail screen and in the staff e-mail.
- A health note, a birth date, an insurer and a policy number are told as "Answered, see the record" in staff's mail and in the sender's own copy.
- The test fails for a health, document number, birth date or bank field of a shipped form that is not on that list. A running site keeps its own e-mail and screen.

## What is left for the owner from this day?
- A paid form or a booking that shows the pre-information form and the contract; a form field's switch "keep this answer out of e-mails".
- Decided since (owner, 2026-12-28, `decisions-made-product-415.md`): one invoice for a customer's orders of a month (#20545), a subscriber skips a delivery or changes it (#20546), goods made from other goods (#20547).
