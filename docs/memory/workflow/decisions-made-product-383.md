---
name: decisions-made-product-383
description: Decisions made, product part 383 (2026-12-25, architect): a kuruş Paraşüt cannot reach, a brief with 3D off, a cart staff filled, a returned purchase's cost, a method's orders, the loop steps
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-382.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## Who is told that Paraşüt got an order one kuruş lower? (architect, 2026-12-25, PR #20759)
- An order total Paraşüt cannot reach goes there one kuruş lower. Staff are told: in Send's answer, on the e-Document card and on View Order.
- The buyer's papers and the printed invoice do not name it: what the buyer paid is the order's total.
- The external API names the amount sent to Paraşüt where it differs from the order's, read only; the storefront API does not.

## What does an assistant's brief say while 3D drawings are off? (architect, 2026-12-25)
- The one sentence Pinegrap AI gives as the reason, and nothing else of 3D: no tool, no guide, no list of things.

## What happens to a cart staff filled for a customer? (architect, 2026-12-25, issue #20752)
- The abandoned-order reminder of a cart that a "Log in as User" session started or changed is cancelled, by a row the reminder's pass already reads; no column marks the order.
- A cart the customer goes on with later in their own visit stays unreminded for that cart; a new cart of theirs is reminded as any other.
- A cart quote staff sent keeps its reminder: the customer was sent that cart. A panel user's own cart is reminded as before: staff are customers too.

## What does other stock read once a purchase is returned whole? (architect, 2026-12-25, issue #20692)
- A purchase returned whole is nobody's cost. Other stock of the product without a cost of its own reads "cost not known", never the returned purchase's price, also where the documents move stock.
- Stock that has a cost keeps its own average.

## Does Edit Shipping Method need an index to ask for its orders? (architect, 2026-12-25, issue #20756)
- No. The screen asks once on opening whether an order used the method; `ship_tos` has no index for it.
- At a million rows a method in use answers in 2 ms and an unused one in 0.4 s (measured by the PR's worker; confirmed 1, 2026-12-25).

## Where does an order that waits for its proof stand? (architect, 2026-12-25, PR #20675)
- It stays in "To ship".

## How are the 3D plan's loop steps cut? (architect, 2026-12-25)
- TH13a: the loop a person makes in the drawing's panel, after TH9 (PR #20806). TH13b: the loop an assistant asks for and the background way, after TH6 and TH13a.
