---
name: bug-hunt-areas-flow-whatsapp-box
description: Bug hunt of the flow Send a WhatsApp message box (flow_whatsapp_box.php and its canvas fields): the chip names and hidden variables fixed, the issue opened, what was read clean and what was left
---

## What did the hunt read?
- `includes/workspace/flow_whatsapp_box.php` whole; its callers in `steps.php` (check, run, try, the record's person) and the reference check of `ws_flow_problems()` in `flows.php`; `whatsappFields()` and the node's meta in `assets/js/workspace_flow.js`; `pg_whatsapp_message_slots()`, `_components()`, `_value()` and `pg_whatsapp_enqueue()`; tests `workspace_flow_whatsapp`.

## What was fixed?
- The variable chips took the designer's names by position, but the samples column keeps them in the order the variables stand in the message: in "Order {{2}} for {{1}}" the order number's name sat on `{{1}}`, so the owner filled the wrong value. `ws_step_whatsapp_sample_labels($samples, $components)` now maps each name to its variable by the message's text (`workspace-flows-whatsapp-box.md`).
- Choosing a template with fewer variables kept the old values in rows no longer drawn; publishing still read them, so a value naming a deleted box stopped the flow with "reads a value of a box that is not in the flow" and no field to fix. The template choice now empties v(n+1)-v20.
- Tests in `tests/workspace_flow_whatsapp_box_test.php`, red first.

## What became an issue?
- #14352: the WhatsApp Messages card and the survey's WhatsApp template (`pg_whatsapp_message_slot_names()`, `includes/fn/whatsapp_messages.php`) name their chips by position too; outside this area.

## What was read clean or left, and why?
- A message the queue refuses (consent, WhatsApp off at the send) with no e-mail in its place ends the box on its done exit with `sent` 0, as the SMS box's consent refusal does; `sent` tells the two apart. Not changed: which exit a refusal takes is a behaviour choice.
- A box saved before the fix may still hold hidden values; choosing its template again empties them.
- The fallback e-mail of a typed number carries no unsubscribe link for a marketing template: a typed address is the owner's own choice, as in the e-mail box (documented).
- Numbers in run sentences show their last four digits; the reference is one per run, box and pass, so a rerun is no second message.
