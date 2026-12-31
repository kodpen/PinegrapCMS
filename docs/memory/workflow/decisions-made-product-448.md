---
name: decisions-made-product-448
description: Decisions made, product part 448 (2026-12-28): a mailing group's switch when an assistant fills it; a customer is told when staff take back their skip; the rows of a screen an assistant reads
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-447.md`.

## How does a mailing group's switch stand when an assistant fills the group on an open contact screen? (architect, 2026-12-28, #22894)
- Off. Where an assistant fills the group it sets that group's switch off, names it, and says the person turns it on if the contact agreed. A yes is the person's own act; one that stands on the screen because an assistant chose the group is not that, even if the person saves.
- A no is written as ever. The screen's start for a person who adds the group by hand is not touched (`decisions-made-product-136.md`).

## Is a customer told when staff take back a skip the customer set? (architect, 2026-12-28)
- The rule: when someone else moves the day a customer was told, the customer is told.
- It holds for every skip the customer set and staff take back, with or without a change of goods: the skip's page told a day too. A skip staff set and take back told the customer nothing and sends nothing.
- The staff's sentence names both days before the press. The mail "Subscription Changed" goes with the new day; where the shop has no such profile the sentence says that no mail goes and the shop is to tell the customer. The event row names who took it back.
- Not chosen: a customer's skip taken back by the customer alone. Staff help a customer who phones, as the plan has it.

## How many rows of a screen's list does an assistant read? (architect, 2026-12-28, #22919)
- The first 50 in full, as before; for the rows after them the id and the name alone, up to the number the list shows, and the block says how many came in full. What no longer fits into the screen's text counts as not read.
- A question about a later row's other columns is answered with the list's own tool, never by a guess. Before: asked which of 21 products stand on the screen, it could not tell for rows 51 and on.

Related: docs/memory/commerce/subscriptions-change-shop.md, docs/memory/workspace/assistant-screen-list-order.md
