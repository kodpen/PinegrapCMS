---
name: workspace-flows-customer-no-longer-due
description: When a flow's e-mail, SMS and WhatsApp boxes write to the customer no more: the order or booking was cancelled while the run waited, or the failed renewal ended the subscription
---

## When does a box write nothing to the record's person?
- Asked in one place for the three boxes, as the box runs: `ws_flow_reservation_over_line()` (`includes/workspace/flow_mail_person.php`), called by `ws_flow_mail_person()` and `ws_step_sms_person()` (the WhatsApp box uses both).
- "A new order is placed" and "A product is ordered": the order is cancelled. An order cancelled and restored is written to again.
- "A booking is made", confirmed or moved: the booking is cancelled (#22871).
- "A subscription renewal fails": that failure ended the subscription (`status` `ended` in the event). As a campaign profile of the failure, it says nothing of the end ([[commerce/subscriptions-mails]]).

## And a flow that has words for the cancel?
- A "Read a record" box of the same run that read the order or the booking as cancelled: the box after it writes. Read before the cancel it does not count, nor does another kind of record with the same number.
- A Try of the whole flow has no stored results; it hands the boxes tried before in `tried_reads`.
- A Condition on the Status of the start (`{{trigger.status}}`) on the way to the box, whichever arm the run took: the box writes about the end (`ws_flow_status_asked()`). One on another branch does not count.
- Limit, architect (2027-01-01): in a shop with neither such a Condition nor a "Subscription Cancelled" campaign profile nobody tells the customer of an end by a failed charge. The reason in the run names the Condition.

## What goes on?
- The box settles done with `sent` 0 and the reason, and the run goes on: a notice, a task and a box to a typed address, a contact group or staff work as before. The event and its webhook are as they were.
- Flows of other starts ("A subscription is cancelled", "An order is cancelled") are not asked.
- No flow start of its own hears that a failed charge ended a subscription: "A subscription is cancelled" is not told of it (`pg_subscription_webhook_event()`). The "Subscription Cancelled" campaign profile writes that mail.
- A subscription that ended by something else while the run waited, or was paid since: the mail goes, with the fields as they stand then.

Tests: `tests/workspace_flow_mail_person_test.php`.
