---
name: mail-priority-hours
description: A support box's first-answer hours per priority (Low, High, Urgent beside Normal's), their settings key, the order rule Low ≥ Normal ≥ High ≥ Urgent and where the target is used
---

## Where are they set?
- Box form, Answers tab, under "Support box", after "Resolve within (hours)": "First answer within (hours) by priority" with Low, High and Urgent fields (placeholder "As Normal"). Normal's is "First answer within (hours)" itself.
- Settings JSON key `priority_hours` `{"1":h,"3":h,"4":h}` (no column), at most `WS_MAIL_FIRST_REPLY_MAX`; empty or 0 follows the box's own target. Read by `ws_mail_priority_hours($box, $kept)` (a plain box answers none; `$kept` for its form), kept unchecked while the box is plain.

## What order must they keep?
- Among the filled fields, Normal's included: Low ≥ Normal ≥ High ≥ Urgent. An empty field follows Normal's and is left out; equal hours pass; with Normal empty only the filled others are compared.
- `ws_mail_priority_hours_input($post, $normal)` (Normal's checked hours from `ws_mail_first_reply_input()`) asks `ws_mail_priority_hours_out_of_order()`, which names the first field that rises above a lower priority's; Normal's is `first_reply_hours`. The form marks it: "A higher priority cannot have more first-answer hours than a lower one."
- Hours saved out of order before the rule are read as they are and never rewritten; a support box's next save is refused the same way until they are put in order.
- Architect (2026-12-19, agent channel message 4415): first-answer hours do not rise with priority; an earlier out-of-order box is warned at its next save, not rewritten.

## Where is the target used?
- `ws_mail_priority_reply_hours()` picks it; used by the list (row time in red, "First answer overdue" filter), the channel card (`mail.php`) and the API's `first_reply_due_at` and `overdue` (`ws_mail_conversation_reply_hours()`). The resolve-by time stays one per box.

## Tests?
- `tests/workspace_mail_priority_test.php` (`test_workspace_mail_priority_hours_input`, `test_workspace_mail_priority_hours_order`).

Related: docs/memory/workspace/mail-priority-source.md, docs/memory/workspace/mail-resolve-by.md
