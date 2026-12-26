---
name: decisions-made-product-372
description: Decisions made, product part 372 (2026-12-25, architect), rules only: what View Order's refund by lines takes back, what an application with workspace:read alone reads
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-371.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## What does View Order's refund by lines take back? (architect, 2026-12-25)
- What a return's refund takes back. The lines noted on `order_refunds` count in what the order still holds, as returned lines do.
- Folder access and membership days the lines gave go through the functions the return's refund uses, for the account or the contact the order gave them to.
- A gift card line: a card money was taken from refuses the line with a sentence naming the card; an untouched card is refunded and expired in the same save, under the card's lock.
- Lines refunded before the change keep what they kept.
- One test walks what giving a unit's money back does (points, tickets, access, membership, a gift card or key, commission, the credit note, the mail) for both ways.
- It lands before the release.

## What does an application with `workspace:read` alone read of a change? (architect, 2026-12-25)
- A record's name and values only with the scope that kind of record is read with, from the one list (`decisions-made-product-368.md`). A change of a kind it has no scope for is listed with its type, number and tag and nothing else.
- The same list is asked where a # tag in a message is turned into a record's name, where a decision written by the record drawer or a scheduled action is read, and by the search of the decisions, which matches only what the answer may show. Nothing stored is rewritten.
- The kind comment: reading its values needs `comments:read`. Proposing it is taken as before, since a person decides it.
- The upgrade notes say what an integration with `workspace:read` alone no longer reads, and the scope to add.

Related: docs/memory/workflow/decisions-made-product-368.md, docs/memory/workflow/decisions-made-product-371.md
