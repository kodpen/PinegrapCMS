---
name: automatic-emails-as-flows-hunt
description: Bug hunt of the seven automatic e-mails kept and edited as flows (2027-01-01): an SMS box added, two flows, a pause, the owner disabled, the survey beside the review; fixed, read clean, left
module: cart_recovery_weak, order_ship_mark, feedback_sends
---

## What was walked?
- The seven starts of [[workspace-flows-mail-starts]] on a sandbox, in a shop that lives with their flows: a second mail and an SMS added, paused, doubled, with customers under way, the site's zone not the server's.

## What was fixed? (#24108)
- An SMS or WhatsApp box went out after the cart was ordered, the credit spent, the access bought again or the order no longer to be reviewed; only the e-mail box asked. Now all three ask the family's not-due question (`ws_flow_record_not_due()`), and WhatsApp's e-mail in its place stays back too.
- A left cart's SMS or WhatsApp found no number unless the customer had reached the billing step. The number typed in the cart comes first, then the contact's mobile.
- A live flow whose owner is disabled, out of the team or no longer staff counted as "told by mail" (`pg_event_flow_mails()`), so a price rise was told by nobody and the shipped and booking hints promised a mail.
- A delivery survey went to a customer a flow had asked for a review of the same order: only the profile's campaign was read. Now `pg_order_review_flow_asked()` too; a run whose messages were not due does not count.
- Quick setup and Automatic sends offered the recipe of an automatic e-mail without a word beside a live flow that sends it already (`ws_flow_quick_overlaps()`). "Write about a product after it is ordered" has no note: one flow a product is how it is meant.
- "What weakens recovery" missed the carts without a yes once the left-cart profile was a flow.

## What read clean?
- Two cards, two accesses and two carts of one person; names with quotes, addresses with capitals; permission withdrawn between start and mail; a Wait until `{{trigger.last_day}}` or `{{trigger.expires_at}}`; a contact merged or deleted while the run waits.
- A cart flow paused and resumed: the carts left meanwhile are found, one a customer; two general jobs at once send one mail (confirmed 1, 2027-01-01).
- The run's list and Try say why a customer got no mail.

## What holds by decision?
- More days before the end of access do not catch up people whose new moment is past; fewer days tell a customer again ([[commerce/access-ending-mails]]).
- What fell due while a flow was paused starts nothing later, but for a left cart of the last week.
- A disabled owner's starts wait and go when the account is enabled; the question before disabling names the flows.

## What was left?
- The card of a held renewal says "The customer gets no e-mail." where a flow sends one: #24114.
- Not tried: a day of a clock change, the days of access changed while more than 60 starts wait (those for the old number are let go, read in the code), a real SMS or WhatsApp service.

Tests: `tests/workspace_flow_message_not_due_test.php`, `order_ship_mark_test.php`, `order_flow_starts_test.php`, `workspace_flow_ready_second_hunt_test.php`, `cart_recovery_weak_test.php`.
