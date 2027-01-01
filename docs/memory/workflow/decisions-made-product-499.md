---
name: decisions-made-product-499
description: Decisions made, product part 499 (2027-01-01): a skipped delivery closes the folder a subscription gives without days, until the next payment
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-497.md`.

## Does a folder a subscription gives without days stay open in a period the customer skipped? (owner, 2027-01-01, agent channel, message 14448)
- Before: it stayed open while the subscription ran (owner 2026-12-28), so a customer who skipped the delivery after every charge had seven months of it for four payments, and the shop cannot switch the skip off.
- How it came up: a bug hunt of a subscriber's months tried it on a sandbox.
- The ways offered: it stays open; it closes in the skipped period.
- Owner: it closes in the skipped period.
- Decided: it closes at the end of the paid period and opens again with the next payment, the rule of the gap of access sold by days. The question before the skip, My Account, the API and the assistant say so; the closed page says why; staff see the reason.
- Not changed: a pause and a cancel, access sold by days, the store-wide private folder.
- Architect (2027-01-01, message 14461), the shape under it: no column and no setting.
- Running sites: nothing changes for them, store-run subscriptions come with 2026.11.0.

Related: docs/memory/commerce/subscription-skipped-month-closes.md, docs/memory/workflow/decisions-made-product-497.md
