---
name: order-line-proofs
description: Proofs of order lines, start here: a proof per line with versions, the buyer's answer by a signed link, an order that waits, the reminder; which file holds what, PF1 to PF4 with PRs, left out
---

## What is it, and why?
- A shop that makes to order (print, engraving, signs, cakes, tailoring) shows the buyer a proof before it makes the piece. Before, this ran through a form record with comments: View Order did not name it, "approved" was plain text, nothing held the order and nobody was reminded.
- Owner (2026-12-25, agent channel poll 493): a proof flow per order line (`workflow/decisions-made-product-341.md`). Poll 497: its own table and a mark on the product (`workflow/decisions-made-schema-109.md`). Poll 514: the line keeps the mark it was sold with (`workflow/decisions-made-schema-115.md`).

## Which file holds what?
- `order-line-proofs-model.md`: `order_item_proofs`, versions and states, when a line or an order waits, the signed link, the switch "Needs a proof before it is made" (PF1, #20513).
- `order-line-proofs-panel.md`: the block "Proof" of View Order, the badge and filter of the orders list, the shipping doors (PF2, #20675). `order-line-proofs-bell.md`: the bell rows. `order-line-proofs-refunded-line.md`: a line refunded or returned in full.
- `order-line-proofs-buyer.md`: `proof.php`, who opens a proof's file, the classic order view, the mails (PF3, #20672). `order-line-proofs-widget.md`: the designed order page; `order-line-proofs-reminder.md`: the reminder and the card "Proofs" of Site Settings (PF3, #20822).
- `order-line-proofs-api.md`: the Site API, MCP, the events, a person's export and erasure (PF4, #20863). `order-line-proofs-storefront.md`: a buyer's own order over the storefront API.

## What does every part keep?
- A version is evidence: its file, note and answer are never edited or deleted by staff; a proof sent by mistake is replaced by the next version. An answer is given once, to the newest version only.
- Waiting is shown, never an order status: the badge, View Order, the order view widget and the API read one function. The product's mark of today is never read: a line waits by the mark it was sold with, so lines from before never wait.
- A line that waits is not shipped; who manages commerce may ship it with a reason, written to the activity log. A marketplace line reported as shipped waits for nobody.
- The buyer answers by the signed link or signed in as the order's owner, with no account asked; the answer keeps the name typed, the words and the time, no address of the device. At most 10 answers an hour for a line.
- The file lies in a folder no visitor reaches and opens through the one question every file door asks.
- Mails in the order's language; the API and MCP reach whatever the panel does.

## What was left out?
- Drawing on the proof or pinning a comment to a place of it: the answer is words.
- A proof before the order is paid, and a price that changes with the answer.
- The link between an order and the form record it made (`forms.made_by_order_item_id`, poll 494) is a task of its own.

Related: docs/memory/commerce/order-line-overview.md, docs/memory/commerce/product-form-uploads.md
