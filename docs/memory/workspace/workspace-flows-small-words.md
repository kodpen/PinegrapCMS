---
name: workspace-flows-small-words
description: What the flow screens say about a far date, a redirect, a closed approval and an outcome, whom an approval box offers, and which records "Change a record" lists
---

## Whom does the box "Ask for approval" offer?
- The people who can answer in the channel picked: `ws_approval_choices()` through the read action `ws_flow_approvers`, asked again when the channel changes and kept a minute. A person already chosen who cannot answer there stays in the list, marked, so the choice can be taken off. Publish refuses them as before.

## What is said about a date more than 90 days ahead?
- A Wait box with a typed date that far gives the warning `far_date` while the flow is edited (`ws_flow_delay_warnings()`). It does not stop publishing: the 90 days count from the moment the box runs, and a flow may start later ([[workspace-flows-delay-box]]).

## What does a web request answered by a redirect say?
- `ws_scheduled_redirect()`: that the address answered with a redirect, which is not followed, and that the final address is to be written in the box.

## What does a closed approval say?
- The reason, in the refusal of a late answer (`ws_approval_closed_error()`): decided, closed by hand, or the deadline passed. On the card a person who had not answered reads as not having answered, no longer as "Waiting".
- The reason reads the channel and the answers, so a list never asks for it a line: the bell (`ws_bell_act()`) leaves a closed or overdue request out before the check.
- A request with a question sent with no answer stays open and says that an answer is needed.

## Which records does "Change a record" list?
- Those with something a flow can change there (`ws_flow_change_offers()`); a kind already saved in a box stays shown ([[workspace-flows-change-box]]).

## Why does the run panel show words for an outcome?
- `runValueOf()` keeps the code in the value and adds the words for `outcome` and `status`; a filled text still shows the code, for that is what was sent.
- "Member ID" is the label an install gives it in the settings; the shipped default is translated by `pg_member_id_label()`.
