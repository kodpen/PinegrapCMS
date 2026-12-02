---
name: decisions-made-product-141
description: Decisions made, product part 141 (2026-12-02): a cancelled order's stock is put back, asked by a switch in the order screen's cancel box; without a box, unless the order has a tracking number
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-140.md`.

## Does a cancel put the order's stock back? (owner, 2026-12-02, agent channel poll 22, message 340)
- Before: a cancel on the site (the customer's own, the order screen, the orders list, the API, the Workspace) put nothing back; only a marketplace's own cancel did. An order cancelled before it was shipped left its goods on the shelf and the stock short.
- How it came up: the architect's third tour of dev.pinegrap.com on 2026-12-02, cancelling a counter sale.
- The question, with the ways offered: asked in the cancel box; always, with no question; as it is, the box saying so.
- Owner: "İptal penceresinde sorulsun".
- Decided: the order screen's cancel box has a switch "Put the stock back": on for an order with no tracking number, off for a shipped one, and the person may change it. Paths with no box (the customer's cancel, the list, the API, the Workspace, the automatic cancel of an unpaid bank transfer) apply the same default.
- Only what the sale took goes back (`stock_taken`). A restored order takes it again, as far as the stock holds.
- Not changed: a marketplace's own cancel, which puts back always; a customer return's restock; event places and tickets; orders cancelled before.
- Running sites: nothing stored changes for past orders; from the update on, a cancel of an unshipped order raises the stock by what the sale took.
- Plan: `plans/cancel-stock-put-back.md`, steps CK1 to CK3.

Related: docs/memory/workflow/decisions-made-product-140.md, docs/memory/plans/cancel-stock-put-back.md, docs/memory/commerce/order-stock-taken.md
