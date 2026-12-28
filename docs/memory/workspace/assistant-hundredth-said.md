---
name: assistant-hundredth-said
description: The line "You wrote 400 TL; this sets ₺4.00" on a proposed change's card where the check for a hundredth cannot tell which sum is meant, and the same told to the model
module: order_currency
---

## What does the person see where the check cannot tell the sum?
- The card as it is, with one line more: "You wrote 400 TL; this sets ₺4.00". Only where the check gives up and the amount is exactly a hundredth, or a hundred times, of a sum in the person's line. No refusal, and no line where the sums agree.
- The model reads the same in the tool's answer, so its answer names what the card sets.

Related: docs/memory/workspace/assistant-hundredth-refused.md, docs/memory/workspace/assistant-card-currency.md
