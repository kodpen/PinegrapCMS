---
name: assistant-draft-card-amounts
description: The amounts a drafted flow's card names, each with its currency, its "Converted" row, the note under them, and how the canvas says it after "Open as a flow" (#22401)
---

## What does the card of a drafted flow say of its amounts?
- One row for each box setting that holds money, first on the card: "Unit price: $7.75". The label is the field's; a condition's row, and one of two boxes with the same field, carries the box's name.
- Under them the row "Converted: ₺400.00 = $7.75 (1 USD = 51.604 TRY)", the row a plain record change has. It is drawn only when the site converted something.
- An amount nobody named a currency for stands there as well, so "$0.08" is seen before "Open as a flow" is pressed.
- Of a draft that changes a flow only the boxes it adds or sets are named, as in [[assistant-draft-currency]].
- Before them a row "Records agreement to e-mail" names each step that sets a contact's opt-in (`ws_flow_draft_opt_in_rows()`); a no has none, a value of the run has one. Such a step runs without asking, as a person turns the flow on.
- The rows are named `agreement_…`, `amount_…` and `converted`: the channel's card hides `box_…` rows beside the small picture of the flow, never these.

## Where do the figures come from?
- `ws_flow_draft_amounts()` (`flow_draft_amounts.php`) reads the kept graph with the helpers of `change_currency.php`; nothing is converted there. The unit of each box is the one `ws_change_currency_boxes()` names.
- An amount kept in another currency than the shop's (a workflow table's column, a document) is written in its own; where its currency cannot be told, no row.
- The words of the conversion are kept with the draft (`converted` of the snapshot) as the flow is drafted, taken from what the site wrote, never read out of the assistant's own reason.

## Why was it not seen before?
- The words stood in the entry's `reason`, which `ws_talk_change_card()` did not read: two drafts, one with $7.75 and one with $0.08, looked the same in the Assistant column (#22318, #22401).
- Now a waiting draft's notes are the quiet line under the rows, without the conversion said twice. A drafted scheduled action keeps its "Converted: …" in that line.

## And on the canvas?
- The strip over the canvas lists the draft's notes. On the Flows screen they are handed to it; from any other screen `pg_assistant_cards.js` keeps them in the tab (`sessionStorage`, `pg_flow_drafted`) and the canvas takes them once, for that flow only. A draft that changes a flow has no strip: "The assistant drafted this flow" is not true of it.
- A draft opened from a channel's card has no strip: its card says it all before.

Related: docs/memory/workspace/assistant-draft-currency.md, docs/memory/ui/assistant-panel-flow-draft-card.md
