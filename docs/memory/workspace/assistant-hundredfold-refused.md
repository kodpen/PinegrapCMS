---
name: assistant-hundredfold-refused
description: A flow's condition a hundred times the sum the person named ("40000" for "400 TL"), or a sum sent converted already, is refused; how a refusal names the unit of each setting
module: order_currency
---

## Why did a drafted flow wait for a hundred times the order total?
- "When an order passes 400 TL set the price to 400 TL": the condition takes whole units (400), the price hundredths (40000). The refusal of a price sent as 400 ([[assistant-hundredth-refused]]) said "send 40000" and the model changed both, so the condition was 40,000 TL, and nothing refused it (#22471).

## What does a refusal say of the units now?
- The unit of the setting it refuses, the value to send, and the unit of the call's other settings with what stands there: `This field takes a whole number of hundredths, in every currency: send 40000. check takes whole units: 400 there is "400 TL".` (`ws_change_currency_units()`). A call whose settings share one unit is told nothing of others.

## When is a hundred times a sum refused?
- Where the setting takes whole units: a flow's condition on money, "Find records", a scheduled action's count in money. `ws_change_currency_slip()` finds it beside the hundredth, so every door that asks `ws_change_currency_unsaid()` has it, a flow's job and Claude's answer too.
- It passes when the line holds the large sum as well ("400 TL" and "40.000 TL", in any form), when another amount of the same box is the person's sum, and when the line counts a hundred things ("100 adet", "100 katı", "a hundred orders").
- "5.000" is read as five thousand here, never as five: 500 for a tenth of it passes.
- A setting in hundredths is not asked this.

## What is a sum converted already?
- 19.38 sent with the currency TRY for "1.000 TL" in a shop in dollars: the site would convert it a second time ($0.38). Refused with `send 1000`, in a change card too (`send 100000`). Before, the model saw it in the site's note and drafted once more, and the wrong card stayed beside the right one.

## Can a wrong draft still stay beside the right one?
- Not from a refusal: a refused call makes no card. A flow drafted again in the same answer takes the earlier draft's place when it has the same name, or changes the same flow and every box the earlier one did; under another name both stay ([[assistant-draft-start-condition]]).

## What is not caught?
- A wrong amount that is another sum of the line: with "4 TL" and "400 TL", 400 whole units meant for the 4.
- A bare figure in the condition ("toplam 1000'i geçerse"): no price word leads to it.

Tests: `test_change_currency_hundredfold*`, `test_change_currency_converted_twice` in `tests/workspace_change_currency_test.php`, `test_draft_currency_hundredfold*` in `tests/workspace_draft_currency_test.php`. No real model was asked.

Related: docs/memory/workspace/assistant-hundredth-refused.md, docs/memory/workspace/assistant-draft-currency.md, docs/memory/workspace/assistant-card-currency.md
