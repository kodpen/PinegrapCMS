---
name: assistant-draft-currency
description: A sum named in another currency in a flow or scheduled action an assistant drafts: which boxes hold an amount, in which unit, how it is converted and held
---

## What happens when a person names a sum in another currency for a flow or a scheduled action?
- The same as on a change card ([[assistant-card-currency]]): "satış 100 TL'yi geçerse" in a shop in dollars is given as written with its currency, the site converts it, and the draft's card has the row "Converted: ₺100.00 = $1.94 (1 USD = 51.604 TRY)" under the draft's amounts ([[assistant-draft-card-amounts]]). The model is told the same words.
- Before, the figure was set as dollars, about fifty times too much, and nothing said so.

## Where is the rule?
- In `change_currency.php` alone: `ws_change_currency_to_base()` converts, `ws_change_currency_held()` holds amounts against the person's words. `change_currency_draft.php` only knows where a draft keeps its amounts.
- `propose_flow` takes `currency`: a code, or an object of box id => code. Claude's answer takes it on its change of type `flow`. A condition of a scheduled draft carries its own `currency`, which the drafting call is offered.

## Which boxes of a flow hold an amount, and in which unit?
- A condition on a count in money, a condition on a money value a "Read a record" box read, and the conditions of a "Find records" box: whole units, as a person writes them.
- A condition on a money field of a record, and the fields of a "Change a record" box: minor units.
- The cells and row conditions of a workflow table: minor units in the column's own currency, asked for and never converted.
- An amount sent in the other unit, a hundredth or a hundred times the person's sum, is refused with the value to send ([[assistant-hundredfold-refused]]).

## What is held when a flow that exists is changed?
- The boxes the changes add or set. An amount already in the flow is the person's.

## What is not covered?
- A figure kept in a "Constants" box, a flow's variable or a text: the box does not say it is money.
- An ERP invoice's total, which is in the document's own currency, an amount of what started the run (`{{trigger.amount}}`), and a proposal of an application, which has no person's words to hold it against (its `currency` is converted).

Related: docs/memory/workspace/assistant-draft-card-amounts.md, docs/memory/workspace/assistant-card-currency.md, docs/memory/workspace/workspace-flow-ai-drafts.md, docs/memory/workspace/workspace-scheduled-draft-ai.md
