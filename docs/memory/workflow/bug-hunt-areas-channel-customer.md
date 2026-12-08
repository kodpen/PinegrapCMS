---
name: bug-hunt-areas-channel-customer
description: Bug hunt of the customer a Workspace channel is about (customer.php, workspace_conversation_timeline.js), 2026-12-08, #14249: five faults fixed, one issue opened (#14244), what read clean
---

## What was looked at?
- `includes/workspace/customer.php` whole: the three kinds, the ties through the contact, the channel's head and form (`ws_customer_present()`), the input check, the channels of a customer, New sales quote's account, the identity, summary and card, the lead step's helpers. `assets/js/workspace_conversation_timeline.js` whole: the pure layout parts, reading, drawing, the card, pointer, wheel and keys.
- Tests: `tests/workspace_channel_customer_hunt_test.php` (new), `workspace_customer_card_test.php`, `workspace_customer_summary_test.php`, `workspace_api_channel_customer_test.php`, `workspace_conversation_timeline_test.php`, `workspace_lead_intake_test.php`.

## What was fixed in #14249?
- A customer deleted since it was chosen showed as a "Deleted record" chip in the channel's head, its settings form and New task's tag: `ws_customer_present()` kept a tag `ws_refs_resolve()` marks `gone`. The pure `ws_customer_present_build()` now answers null for it, as `ws_customer_identity_build()` already did for the Summary card.
- With Accounting off, listing a channel about a current account wrote `contact_id = 0` (`ws_customer_contact_of()` answers 0 then), so the address book, mail routing and the lead step lost the channel until it was opened again with Accounting on. `ws_customer_tie_readable()` keeps the sync to kinds whose contact can be read.
- A lead whose first name (or company) is only `#` and spaces got an empty channel name, which `ws_channel_create()` refuses, so the lead step failed. `ws_lead_channel_name()` now strips first and moves on to the next candidate.
- The conversation timeline card's wait read "60 min" for 59 min 30 s to 59 min 59 s; `timelineWait()` now counts in whole minutes first (1 h 0 min).

- The timeline's turns, legend and card took a colour by the order a writer first wrote, not their own: a user whose face and message are red could get yellow turns. The server now sends each writer the theme of their face (`ws_conversation_timeline_theme()`, `people[].theme`), and `timelineTone()` and the `.ws-ctl [data-tone]` rules draw it in both themes. Reported by the owner through the coordinator.

## What became an issue?
- #14244: the panel's channel create and update take a contact outside a user-role reader's contact groups; only the API refuses it. The fix in `ws_customer_input()` would also change the lead step for a role-3 flow owner, and the panel path is outside this area.

## What read clean?
- `ws_customer_input()` kinds and refusals, `ws_customer_channels()`, `ws_sales_quote_account_pick()` and its right asked first, identity narrowing by contact groups, the summary's rights and money (minor units rounded), order WHERE (counter sales by contact and account), cart quote and form rows, `ws_lead_email_pick()`.
- The timeline: runs, layout, zoom range and fit, pick, place, span, jump, keep by id, read tokens, the card's keys and focus, pinch and drag, the brake on reads.
