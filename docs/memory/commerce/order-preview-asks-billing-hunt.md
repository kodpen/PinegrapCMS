---
name: order-preview-asks-billing-hunt
description: Bug hunt of the Order Preview that asks the buyer's details on a site without a billing page (2026-12-31): what was fixed, what read clean, what was left
module: order_preview_billing
---

## What was hunted?
- The billing block of the Order Preview (classic page and designer widget) as buyers and shops use it: a cart changed in another tab, a refused payment, codes tied to a buyer, a signed-in buyer, languages and currencies, orders of every kind.

Related: docs/memory/commerce/order-preview-asks-billing-rule.md, docs/memory/commerce/order-preview-asks-billing-widget.md
