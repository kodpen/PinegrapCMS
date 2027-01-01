---
name: subscriber-months-hunt
description: The bug hunt of a subscriber's months with more than one thing at once (2027-01-01): changed and skipped, changed twice, paused past the end of the access, two subscriptions of one folder, refunds
module: subscription_folder_access_change, subscription_skip_ends, subscriptions_account
---

## Which area was hunted?
- A store-run subscription through months in which a change of product, a skip, a pause, a refused charge, a refund and a second subscription meet: what the customer, the shop, the assistant and the daily job say and do about the next charge, the folder and the membership (#24083).

## What was fixed?
- Changed from a folder by days to the same folder without an end, then skipped: nothing said that the access ends before the later charge (`subscriptions-skip-ends-access.md`).
- Changed to a product with a folder or membership days, before its first charge: the question before a skip named the end of an old purchase as this subscription's.
- Changed while paused: "Access Ends Soon" led to the cart with the earlier product, a second subscription unsaid (`access-ending-mails.md`).
- A folder a second subscription gave at the charge that left it, closed with that one and opened again by hand by the shop, closed at the next charge (`subscription-change-closes-folder.md`).
- Paused past the charge day, then changed: no word that the old access ends, when days bought beside it reached past the day that had gone by.
- Paused past the charge day, then cancelled: the Subscriptions screen and the assistant's card said it runs until the end of the paid period; it ends at the next run (`subscriptions-account.md`).
- "Change product or quantity" named a charge day that had gone by for a paused subscription; its own page named none.

## What read clean?
- On a sandbox, by the functions the job and the screens call, a clock moved day by day and a stand-in for the charge, 35 stories of up to four charges. (confirmed 1, 2027-01-01)
- Changed twice before a charge, and back to the first product: nothing closes. Changed back after a charge: the product in between closes at its own next charge.
- The first charge after a change refused, then paid on the third day: the old folder closes that day. Refused to the end: it closes with the subscription.
- A product switched off after the change is charged and gives its folder.
- A renewal order or the first order cancelled and restored, before and after the charge that left its product; a longer membership refunded and restored.
- Two subscriptions of one folder or membership, one changed, paused, cancelled or skipped; two lines of one order.
- Skipped, paused and resumed, before and after the later charge day.
- The access mail's and the membership warning's rules in each of these states.

## What was left?
- Resumed after the access or the membership ended, nothing tells of the days until the next charge: #24089 waits for a decision.
- Read only: the API's answers and its dry run take the day and the sentence from the same functions; the flows start where the mails do.
- Not tried: a real card payment, a sent e-mail, My Account as a page (its section was drawn by its function).

Related: docs/memory/commerce/subscriptions-skip-change-hunt.md, docs/memory/commerce/subscriptions-overview.md
