---
name: decisions-made-product-266
description: Decisions made, product part 266 (2026-12-20): a back-in-stock notice and a waiting list mail go out in the language of the visitor who asked; schema approved: stock_notify.language
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## In which language does a back-in-stock notice go out? (owner, 2026-12-20, agent channel poll 328, channel message 4573)
- Before: the language of whatever request brought the stock back (#17069); since PR #17065 always the site's source language, with the link to the source-language page (`commerce/back-in-stock-mail-language.md`).
- Offered: the language of the visitor who asked, by a `language` column on `stock_notify`; always the source language, no schema change. Owner: "İsteyen ziyaretçinin dilinde".
- So: a request keeps the language of the page it was left on. The mail (and the SMS and WhatsApp text) is written in that language and its link opens the product page in that language; an event's waiting list mail the same.
- Schema approved: `stock_notify.language`, one migration step of 2026.11.0 with the idempotent helper. An empty value is the source language, so rows from before the step go out as today.

## What is the architect's, not his?
- The column's type and the step's number; how the sender switches language per row and puts the request's language back.
- Architect (2026-12-20): a language the site no longer serves when the notice goes out falls back to the source language; a device notification keeps its own subscription's language.

Related: docs/memory/commerce/back-in-stock-mail-language.md, docs/memory/commerce/back-in-stock-notices.md
