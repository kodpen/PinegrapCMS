---
name: workspace-flows-access-ending-start
description: Flow start "Bought access ends soon" (access.ending): the box's days before the last day, the job pass that announces it, its key, the e-mail box's access fields, when its mail is not due
module: access_ending_mails
---

## How many days before does the start fire?
- The start box has "Days before the last day" (`days_before`, 1 to 90, a new box 7), kept in its settings and in its anchor's rule. A box starts only on its own number, so two live flows with 7 and 30 days each start once for one access.
- `pg_event_days_before()` (fn/events.php) reads the number for the box, the rule and the pass: no value is 7, an empty one, a word or 0 is 1, above 90 is 90. The API and an agent's patch go through it too.
- A send time is a Wait box after the start.

## Who announces it?
- `pg_access_ending_mails_run()` alone, after the profiles ([[access-ending-mails]]), with `pg_event_record()`. The pass runs while a profile is enabled or a live flow waits (`pg_access_ending_flow_days()`), and asks once for each number of days of the live boxes.
- An access is due as for a profile (`pg_access_ending_told_sale()`): the start of the last day less the days, held by no other right, renewed by no subscription, given by an order.
- Values: `user_id`, `folder_id`, `folder_name`, `last_day`, `days_before`, `order_id`, `order_number`. No link.
- The `_key` is account, folder, last day and days: the same access told twice starts a flow once, and a new last day starts it anew.

## What does a pass cost when many end on one day?
- About 23 queries a buyer: 300 buyers ending on one day took 7,123 queries and 1 second; three numbers of days with a few due rows took 222.
- The flows start in order over several job ticks; none is dropped ([[workspace-flows-starts-wait]]).

## Which fields does the e-mail box have?
- `^^access_product^^`, `^^access_last_day^^`, `^^access_buy_url^^`, `^^access_name^^`, from `pg_access_ending_content()` as the box runs (`flow_mail_fields_access.php`, [[workspace-flows-email-record-fields]]).
- The link is there only in the mail to the customer alone, with no BCC, and never in a subject: with the product off sale it opens the customer's own order.
- The mail goes to the account's address as it is now, else the order's, in the language of the order that gave the access.

## When is the mail not due?
- After a Wait box, the mail to the customer does not go when the access was bought again and ends later, has no last day any more, is held by another right, is renewed by a subscription, or is gone or its order is (cancelled). The box settles done with `sent` 0 and the reason, and the run goes on.
- A last day moved earlier, or gone by while the flow waited, does not stop it: the mail says the day as it is.
- A typed address or a contact group gets the mail in each of these cases, the four fields empty; the start's own values stay.

Tests: `tests/workspace_flow_access_ending_test.php` (the box really run, `tests/helpers/flow_mail_access_run.php`), `tests/access_ending_mails_test.php`.
