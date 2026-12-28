---
name: assistant-hundredth-said
description: The line "You wrote 400 TL; this sets ₺4.00" on a proposed change's card where the check for a hundredth cannot tell which sum is meant, and the same told to the model
module: order_currency
---

## What does the person see where the check cannot tell the sum?
- The card as it is, with one line more: "You wrote 400 TL; this sets ₺4.00." Before, only the amount stood there, and the words above the card could name another price (#22649).
- Only where `ws_change_currency_slip()` gives up (1 or 99 per cent, a hundred things, words that are no number) and the amount is exactly a hundredth, or in whole units a hundred times, of a sum in the line. Nothing is refused by it, and there is no line where the amount is a sum the person wrote, in figures or in words. "99% off, it costs 400 TL" has the line beside ₺4.00: it is true there, and a per cent may be a tax as well.

## Where is it made?
- `change_currency_doubt.php`. The card of a record and a chain's steps have it in `ws_change_card_warning()`, so propose_change tells the model the same in `card_warns`; a bulk change has it as its card's warning and in `card_warns` of its tool. It is read as the card is drawn, from the request's own words, and nothing is kept for it: an application cannot send one.
- A drafted flow and a scheduled action have it as the first note of the draft, made as they are drafted, and the tool's answer quotes it.

## What has no line?
- A flow drafted in Claude's answer: its amounts are kept converted, without the words it was asked with.

Tests: `tests/workspace_change_currency_doubt_test.php`. No real model was asked.

Related: docs/memory/workspace/assistant-hundredth-refused.md, docs/memory/workspace/assistant-hundredth-words.md, docs/memory/workspace/assistant-card-currency.md
