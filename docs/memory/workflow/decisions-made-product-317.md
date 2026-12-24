---
name: decisions-made-product-317
description: Decisions made, product part 317 (2026-12-23), the architect's calls on three hunt findings: a cart only a pickup location holds, returned goods already sold, a foreign account at zero
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-316.md`.

## Is a product only a pickup location holds removed from the cart before pickup can be chosen? (architect, 2026-12-23, #18853)
- Before: with no method chosen yet the cart was counted at the main warehouse alone, so a product only a pickup location held was taken out before the buyer could choose pickup.
- Architect (2026-12-23): while no recipient has a method, a cart the main warehouse cannot cover is counted at one enabled pickup location that covers it alone. Locations are never added up (#5042).
- Every open pickup location that alone covers the whole cart is offered then, and the deliveries are hidden (#18853).
- Then only the methods of the place holding the cart are offered: delivery methods are hidden while the main warehouse cannot cover it.
- Unchanged: completing the order, the hold on stock, the count once a method is chosen; a cart no place covers is cut as before.
- Why no new decision was needed: the pickup filter already offers a method only while its place holds the cart; this is the same rule read from the other side.

## What does a return say when some of the returned goods were already sold? (architect, 2026-12-23, #18859)
- Before: a purchase invoice returned and entered again after some of its goods were sold put the sold pieces back in stock.
- Architect (2026-12-23): a return or a cancel says how many units it could not take ("3 of 10 pieces were already sold, 7 taken from stock") and names Stock Count as the way to correct it.
- It changes no stock by itself and takes nothing off a later purchase. Why: the software cannot know which later purchase is the correction.
- The missing units are worked out at the return; no column is needed for it.

## What happens to the home currency balance of a foreign account that comes to zero? (architect, 2026-12-23, #18858)
- Before: a supplier's refund at another exchange rate left a balance in the home currency on an account that was square in its own currency.
- Architect (2026-12-23): when a foreign account reaches zero in its own currency, what is left in the home currency is posted as an exchange difference on that movement's date, by `erp_fx_post_difference()`'s entry, keeping the period lock.
- Nothing is posted silently backwards: an account that is at zero today with a balance left says so on its screen and posts it with one press.
- Why no new decision was needed: an exchange difference is already posted when a debt closes; this is that rule for a closing without a document.
