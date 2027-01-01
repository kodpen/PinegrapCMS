---
name: order-cards-pressed-hunt
description: Bug hunt of the change cards about orders, returns, subscriptions, form records and contacts, opened and pressed by people in the Workspace: what was fixed, what reads clean, what was left (#24230)
module: assistant_panel
---

## What was walked?
- The cards of proposed changes that the PRs of 2026-12-31 and 2027-01-01 read as text or ran as functions: proposed over the Site API with an application's key, read by people with and without the right to orders and to the ERP, and pressed.
- Stripe was a stand-in inside the closed network that gives back, refuses, gives back less, answers with an error or answers late; the letters were kept by a stand-in for `sendmail`.

## What was fixed? (#24230)
- A return's refund through the payment service sent the money at one press, with no question and no word of the e-mail (`change-order-state-card.md`).
- Every cancel promised a refund and an e-mail, also where neither came, and still did so once it was applied.
- A subscription that ended with its order was named neither before nor after, not even when it could not be cancelled and its card is charged again (`commerce/order-cancel-subscriptions.md`).
- A restore e-mailed the customer and took the stock again at one press, without Restore Order's list of what it cannot give back.
- "The customer is e-mailed" before a subscription's cancel, on the card and on Subscriptions, where no profile or flow writes (`commerce/subscriptions-held-card-mails.md`).
- After a refund of all the payment money nothing said that the gift card's part is still to be returned.
- A subscription changed to another product named it by its row's number ("Product: 80").

## What read clean? (confirmed 1, 2027-01-01)
- A refund: whole, a part, the rest, beside a gift card, by lines with the ERP on, after a till paid a part back; refused, unclear and less than asked; the order refunded, cancelled or paid back between the proposal and the press.
- A return: through the service, by hand, as store credit, less than asked and then the rest, closed once a till had paid it; its return invoice, which a second proposal does not get.
- Two presses of one card, two people's cards on one order or one return, a refund beside a cancel: Stripe was asked at most once, the other press reads why. A card has no time at which it ends.
- A cancel with a parcel closed for pickup, folder access, membership days, a gift card sold, a booking's deposit, a counter sale, a marketplace's order; the restore after it.
- A subscription skipped, taken back, paused, resumed after its access ended, changed to another product or to more or fewer pieces; its price or status changed before the press.
- A submission completed, by a card and as a step of two chains in one talk: the e-mails named are those that went.
- Two contacts merged under waiting cards of the contact, its order and its subscription: the cards go on to the contact that stayed.
- Who may not read orders sees neither values nor warning; who has no right to bookings or the ERP reads that there is one, not which.
- At 390 px in dark colours, in Turkish, German, Spanish and French: no sentence cut, nothing wider than the screen.

## What reads like a fault and is none?
- "… was refunded on this order after you opened this screen" on a card: the return's own words, kept by decision (`assistant-return-refund-moved.md`).

## What was left?
- No card settles a held renewal and none merges contacts: both are screens alone.
- The cancel's card does not say that an issued invoice stays, as the order's own box does.
- Not tried: an order on an invoice of several orders, a real payment service, the card inside the Assistant's column with a model (it asks with the same sentence, read in the code), a fee's order and a flow in the browser.

Related: docs/memory/workspace/workspace-change-doors-hunt.md, docs/memory/workspace/workspace-change-said-hunt.md, docs/memory/commerce/last-day-left-roads-hunt.md
