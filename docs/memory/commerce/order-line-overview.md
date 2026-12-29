---
name: order-line-overview
description: Start file for the order-line-* files: a line's kept product name and answers, and the proofs a buyer approves before a piece is made, which file holds what
---

## What do these files cover?
- One line of an order (`order_items`): what it keeps of the product and of the buyer's answers, and the proof a shop sends for it before it is made.

## Which file for the line itself?
- The name the buyer saw, kept on the line: `order-line-product-title.md`.
- Two sizes of one product told apart by their code on the withdrawal page and in a return: `order-line-sizes-apart.md`.
- What is printed for a recurring product without a period, or a product with only a SKU or a name: `order-line-empty-period-and-name.md`.
- Staff correct the answers of the product form after the order ("Edit the answers" on View Order): `order-line-answers-edit.md`.

## Which file for a proof?
- Start with the model: the table, the states, when a line or an order waits, the switch on the product: `order-line-proofs-model.md`.
- Staff in the panel, the badge and filter of the orders list, the shipping doors: `order-line-proofs-panel.md`.
- The buyer on the website, the signed link, the mails: `order-line-proofs-buyer.md`.
- The card of the designed order page: `order-line-proofs-widget.md`.
- The reminder and the card "Proofs" of Site Settings: `order-line-proofs-reminder.md`.
- The Site API, the MCP tools and the events: `order-line-proofs-api.md`. The buyer's own order over the storefront API: `order-line-proofs-storefront.md`.

Related: docs/memory/commerce/order-line-proofs-model.md, docs/memory/commerce/order-line-product-title.md
