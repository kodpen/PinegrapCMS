---
name: assistant-asked-together-one-chain
description: Two or more changes asked for in one sentence on things that hang on each other go as one chain in the order asked; what tells the model so, and what a chain does with the single cards kept before it
---

## When do changes go as one chain?
- Two or more changes asked for together, on one record and what hangs on it, go as one `propose_change` of action `chain`, its steps in the order they were asked for. A single change stays a card of its own (issue #21850).

Related: assistant-chain-card.md, assistant-chain-apply.md, assistant-chains-overview.md
