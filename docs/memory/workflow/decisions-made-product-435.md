---
name: decisions-made-product-435
description: Decisions made, product part 435 (2026-12-28): which reads leave the Site keeper's right to publish after reading the web standing; a receipt that pays an exchange order's difference
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-434.md`.

## Which reads leave the Site keeper's right to publish after reading the web standing? (architect, 2026-12-28, #22748)
- One rule: the writer that holds the right sees no words a stranger wrote, except as the reader apart gives them (facts with quotes). What counts is who wrote the words, not which tool brought them.
- The list of the duty's sources: its own addresses, which a person allowed, do not count. Where it names an MCP server's tool it counts: those names and descriptions are written outside.
- The site's homes for articles, their fields and choices are the site's own and never count.
- An article's title, address and day do not count where the record itself shows that a person of the team (a user the panel lets edit that home's records) or the keeper wrote it; they are given as marked data, the title cut short.
- Being live proves nothing: a record a visitor sent counts whatever its status, title included, and so does a record that does not say who wrote it.
- An article's text counts; it may reach the writer only through the reader apart.
- A draft counts unless this keeper made it, by its journal.
- Comments, form entries, orders, mails and every other text a stranger can write close the right. An order of calls is no guard.
- Each read that stops counting is named where the closed list is asked; anything not named counts. A test holds a visitor's record with a planted title: the right stays closed.
- Before, the shipped news duty could never publish by itself: its first call, the list of its sources, closed the right. The right itself: `site-keeper-after-web.md`.

## Does a receipt on an exchange order's invoice pay the order's difference? (architect, 2026-12-28)
- Yes, by the owner's rule that an order follows its invoice (`decisions-made-product-278.md`). One place decides, `erp_invoice_refresh_paid()`, in the same transaction, for every way the buyer's money comes onto that invoice or leaves it.
- Covered: the buyer's own money on the invoice is at least the difference; what the return moved there never counts (`erp_order_exchange_moved()`). The difference is then recorded as paid on the order by the function Payment Received uses.
- Less than the difference: the order goes on waiting, and what it still asks is lowered by the buyer's money already there, so Payment Received, My Invoices, the invoice's e-mail and the late fee ask for the rest alone.
- Once that money no longer covers the difference the order asks for it again, also where staff had pressed Payment Received. The payment mail goes once and names the difference.
- No schema. Before, the order went on asking, and a bulk Payment Received would have booked the difference a second time.

Related: docs/memory/workspace/job-outside-words-mark.md, docs/memory/workspace/site-keeper-alone.md, docs/memory/commerce/order-exchange-press.md, docs/memory/erp/erp-awaiting-transfer-orders.md
