---
name: assistant-refused-field-leaves
description: propose_change: a refused field leaves the kept proposal, a cancelled booking with notify is refused at once, no card is told of while a change waits for a field
---

## A cancellation asked for ends without a card?
- Symptom (#22281): asked to cancel a booking, Pinegrap AI also gave `notify`. The change was kept as a half one that waits for a move, the answer's check dropped it, and proposing it again without `notify` still held it: 3 of 7 tries lost the card.

Related: workspace-change-moves.md, assistant-change-fields-one-call.md, assistant-booking-move.md, assistant-new-records.md
