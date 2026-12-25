---
name: api-sign-in-app-makes-no-gift-card
description: An app connected by sign-in cannot make a gift card by any road that marks an order paid: the one gate its API routes ask, what a call that asked none leaves waiting, whose move makes the cards
---

## Can an app connected by sign-in make a gift card by having an order paid?
- No, whichever route closes the order's invoice or records its payment. A route that would do it for an order whose gift cards wait for the payment answers 403 `moves_money_closed`, a dry run too.
- An application key over the REST API or MCP, a team devices session and the panel are not concerned.

## Why?
- A gift card is money to spend, and an app connected by sign-in moves no money (`workflow/decisions-made-product-202.md`). Architect (2026-12-25): one gate for every route, and a backstop where the cards are made.

Related: docs/memory/api/api-moves-money-path.md, docs/memory/commerce/gift-card-sent-when-paid.md
