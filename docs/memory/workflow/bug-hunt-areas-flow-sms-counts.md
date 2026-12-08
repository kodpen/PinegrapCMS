---
name: bug-hunt-areas-flow-sms-counts
description: Bug hunt of the flow box Send an SMS and the counts on the Flows canvas's boxes (2026-12-08): what was read, the word joiner fixed in the SMS text, what was left and why
---

## What was read?
- `includes/workspace/flow_sms_box.php` whole: settings, problems, check (SMS not set up, marketing identity), the record's person (order, booking, contact, form, received e-mail), marketing consent, the queue's reference and options, the run's sentence, the try's words.
- Its calls in `steps.php` (`ws_step_run()`, `ws_flow_box_try()`, the fill of the text) and `pg_sms_number()`, `pg_sms_dial()`, `pg_sms_check()`, `pg_sms_enqueue()` in `includes/fn/sms.php`.
- `includes/workspace/flow_counts.php` whole, the panel actions `ws_flow_counts` and `ws_flow_runs_list` (node, state, days) and `ws_flow_runs_list()` in `flow_runs.php`.
- The canvas's JavaScript for both in `assets/js/workspace_flow.js` (`smsFields()`, the box's line, `countPills()`, `loadCounts()`, `openCount()`, `countsSide()`): read only, as open PRs held the file.

## What was fixed?
- An SMS whose text took a value with a brace (a webhook's answer, an AI text, a visitor's words) went out with an invisible word joiner (U+2060) after each `{`. `ws_step_fill_value()` puts it there so the run's fill does not read the value as a placeholder. The joiner is outside the GSM 7-bit alphabet, so the provider sent the whole message as UCS-2: 70 characters a part instead of 160, two to three times the paid parts.
- Now `ws_step_sms_do()` passes the filled text through `ws_step_sms_body()`, which drops the joiners. Test `test_workspace_flow_sms_box_body_drops_word_joiners`.

## What was read clean?
- A run without a mobile number ends the box done with sent 0 and the reason; without SMS set up the check refuses it, so a run fails or waits for its retry; a marketing message without consent is done with sent 0.
- The record's person reads with the owner's rights; a marketplace order gives no number; the reference keeps a box run again from queueing twice.
- The counts' grouped read, the days (1 to 30), the rights of a viewer who may not edit, the partial mark past 2000 runs, the runs behind a pill and their last pass.

## What was left, and why?
- `{{record}}` and `{{newcomer}}` in an SMS text come out as the chat's tags (`<#order:12>`, `<@user:5>`): `ws_scheduled_fill()` writes them for chat. The text's "Add value" list does not offer them (only `{{date}}` and `{{time}}`), so only a hand-typed word meets it; the e-mail box writes them the same way. Not changed: how these words read outside a chat is one rule for every text box, not this box's.
