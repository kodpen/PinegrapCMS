---
name: withdrawal-online-hunt
description: Bug hunt over the online withdrawal (2026-12-28, PR #22442), from the button on the shop's page to the money back: what was fixed, what read clean, what was left
---

## What did the hunt walk?
- The public page with its links and its receipt, the last day, the goods without the right, the panel's list, the return it opens and the money's last day, on a sandbox with eight made-up orders; the API and the assistant's reading in the code alone.

## What was fixed?
- A return opened from a statement and closed with nothing sent (or rejected) kept the pieces for good: "There is nothing left in this order to withdraw from." for the buyer, 0 to choose in Record a Return for the staff ([[order-withdrawals]]).
- The refusals, the reasons of goods without the right, "Already withdrawn" and the refusal mail were English on German, French and Spanish pages ([[customer-mails-every-pack]]).
- An item whose last day is before the others' did not say so: the form showed the latest day alone ([[withdrawal-page]]).
- After too many failed lookups the page sent the buyer to the parcel link, which leads to no withdrawal.
- The receipt's Print button did nothing without scripts; it is hidden there.
- Restore Order left a statement its cancellation answered as handled and its goods held; it waits again ([[withdrawal-panel]], issue #22455).

## What read clean?
- The door: one answer for a wrong number, a wrong address and `?order=` of an order that is not there; ten failed lookups of an address, then 429 for a right pair too.
- A second press and a reload make one statement; the receipt goes to both addresses in the statement's language; the signed link goes to the buyer alone.
- Three parcels with one on its way stay open; the last day is open to its end in the site's zone; an ended order is refused.
- A return per address, unsent goods waiting, a partly returned order naming the rest; money due 14 days after the statement, waiting for the goods.
- The shop switched off; 390 px in German, French and Turkish without scripts, light and dark; the list and the statement's screen at 1440 and 390.

## What was left?
- A donation and an account payment can be named as goods can: no rule in memory says whether they should, a question for the architect.
- Not tried: bundles and tickets on a sandbox, a refund with real money, the API over HTTP, a screen reader.

Related: docs/memory/commerce/withdrawal-online.md, docs/memory/commerce/withdrawal-page.md, docs/memory/commerce/withdrawal-panel.md
