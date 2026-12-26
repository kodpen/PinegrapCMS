---
name: decisions-made-product-398
description: Decisions made, product part 398 (2026-12-26, architect): a parcel's units when part of a line is not in the shop, Partially shipped, the Orders list's late counts, a taken-over flow's addresses
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-397.md`.

## What does a parcel mark as sent when part of a line is not in the shop? (architect, 2026-12-26)
- Tried on a database: 36 of 60 units held, the parcel leaves and nobody typed a quantity: 60 read as sent, and when the other 24 came in the waiting order got none and all went on sale.
- For a label, a number typed on View Order and the carrier's news: when the parcel leaves, the software writes the units held as the line's shipped quantity, once, only on a line short of stock, with an audit line; a figure staff typed is never overwritten.
- "Mark as shipped", Import Tracking Numbers, the API and ShipWorks keep the whole line until the owner answers poll 572: his words there are "every line" (`decisions-made-product-123.md`, `-164.md`).
- Marketplace orders, cash on delivery, untracked products and lines with no stock record are untouched.
- Whether one address may hold two packs and two labels waits for poll 571 (`order_packs` has one row an address).

## When does an address read Partially shipped? (architect, 2026-12-26; corrects part 325)
- A recorded figure below the line's quantity wins over "has a parcel": the address reads Partially shipped and stays under "To ship" while units still to send are in the shop. While the rest is not in, it is out of "To ship" and comes back when the goods arrive.
- One rule for the pills, the filters, the menu's count, the shipping report, the customer's order page and the API.

## How does the Orders list open on a very large shop? (architect, 2026-12-26)
- Above a number of orders in the list's period (50,000 as built), the list is drawn at once and the quick filters' numbers are filled in by one request afterwards; below it the screen opens whole. The switch is the number of orders, never the period's length.
- A number has a place of fixed width; a failed count leaves the chip without a number and it still filters. An index for these counts is the architect's to give and was not asked.

## What is said of a taken-over flow's addresses? (architect, 2026-12-26)
- The web start: the new owner's first publish asks once "Renew" or "Keep" for the start's address; the API refuses the publish until the call carries the choice; a line under the start says so until then.
- "Call a webhook" and "Check a web address" boxes: nothing is renewed or asked; a help line under the address says the owner before knew it, until the first publish or until that address changes.
- Variables and stored values come with the flow, and the take-over's question says so.

## What does a bank statement's import ask? (architect, 2026-12-26)
- Which sign is money in when the file has one amount column: guessed from the running balance, asked otherwise. A direction column is mapped per value. A date whose day and month can be swapped is never guessed silently; the balance is checked before the lines are taken in.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/order-shipped-from-facts.md
