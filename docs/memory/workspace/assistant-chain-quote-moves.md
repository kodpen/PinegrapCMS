---
name: assistant-chain-quote-moves
description: A sales quote accepted, rejected, opened again and e-mailed by an assistant (erp_quote actions accept, reject, reopen, mail): what each runs, whom the mail goes to, how it stands in a quote's chain
---

## Which actions does the quote's kind have, and what does each run?
- `accept`, `reject`, `reopen`: `erp_quote_set_status()`, with the moves, the right and the refusals of the quote's own screen.
- `mail`: the function the screen's own "Send by E-mail" runs.

Related: docs/memory/workspace/assistant-chain-return-quote.md, docs/memory/workspace/assistant-chain-apply.md
