---
name: agent-tiers-hunt
description: Bug hunt of the agent risk tiers and undo (agent_tiers.php, 2026-12-19): stock and membership fields made tier 3, undo of a new contact or event refused after an edit; what read clean
---

## What was fixed?
- A stock count (`stock` kind, `quantity`) was tier 2, so an agent allowed reversible changes set it at once (sold out, or oversold). Now tier 3 through `ws_change_tier3_fields()`, the map that also holds an order's `status` / `cancellation_reason`. A flow's change box of stock is tier 3 with it, and an assistant job's change since #16794 (it had its own list of order fields).
- Undo of an agent's new contact or calendar event deleted the record for good even after a person had edited other fields of it: the record check compares only the fields the agent wrote. `ws_agent_undo_touched()` reads the record's last-change time (`timestamp`, `last_modified_timestamp`) and refuses past `decided_at` + 10 s. An event: `undo-new-task-note-event.md`.
- Since #22697 every kind whose deletion is final has this guard: `ws_agent_undo_stamps()` names its last-change column (a new such kind goes in there), and a country with states is refused by `ws_agent_undo_filled()`. Kinds with a bin (product, group, page, file) keep the edit in the bin and are not checked.

## What read clean?
- Unknown kind, action or field, and create-only fields, are tier 3; a batch takes its highest change; one change above the tier keeps the whole answer a proposal.
- `ws_agent_tier_allows()` / `ws_agent_tier_clean()`: 0, 4, "2", null and garbage; tier 1 never applies.
- The tier is read live at apply time; a removed row (`DELETE FROM ws_channel_agents`) reads 1; MAX() over two rows; an archived channel fails `ws_can_post_channel()` before the API stores anything.
- Applying runs `ws_change_apply()` with all its checks in the person's name; the pending-to-applying claim stops a double apply. Undo claims `applied`-to-`undone` once and gives it back on a failed write; a gone record refuses "The record is gone."; a tier 3 change has no reverse and no Undo on the card.

## Were membership and stock flags made tier 3 too?
- Yes. A contact's `member_id` / `expiration_date` and a product's `track_stock` / `backorder` are in `ws_change_tier3_fields()` (`contact`, `product`); the other fields of both kinds stay tier 2. Owner (2026-12-19): they come as a card, like a stock count, because they reach a person's access or buyers at once.
