---
name: workspace-flows-subscription-change
description: Flow starts "A subscription's price changes" and "A subscription is changed": where they are announced, the _key, moved_from_date, the fields at send, when the price mail is not due
module: subscription_renewal
---

## Where are the two announced?
- `pg_subscription_flow_announce()`, called by `pg_subscription_mail_send()` alone, just before the campaign profile is asked: a `price_notice` event is `subscription.price_changed`; `changed` and `charge_moved` are `subscription.updated`. A failure is logged and never stops the mail.
- The data is the webhook's (`pg_subscription_webhook_data()`), recorded for flows alone ([[workspace-flows-mail-starts]]). `new_amount`, `new_amount_date` and `new_amount_reason` of a price change are the notice's own, not the next one to come.
- `_key` is the subscription event's id. The mail about a skip taken back (`charge_moved`) is asked for with a stand-in id of 1, so its key is the newest `skip_taken_back` event; `moved_from_date` holds the day told before.

## What does the e-mail box fill?
- The profile's fields: also `subscription_new_amount`, `subscription_new_date` and `subscription_change_reason`, the last put at the end of a mail to the customer that leaves it out. `subscription_amount` is what is charged until the new date, or what is charged on the next one after a change. The card link and the confirm link are empty in both, whether a confirmation is asked for or not.
- Read when the mail goes (`ws_flow_mail_subscription_told()`): the newest told notice counts. The moved day is said only until the next charge or the next skip.

## When is the price mail not due?
- A later change settled the notice, or the subscription is cancelled or ended: the customer gets nothing and the run says why. Another recipient gets the mail with the new amount empty.
- After a change, a cancelled or ended subscription still mails; the new amount and the reason are empty.

## A change that brings a dearer price: which mail?
- One, where a campaign profile on "changed" is on or a live flow mails the customer at every run (`pg_subscription_told_by_mail()`): that mail tells the rise too. Else the price mail goes, and `changed` is told as well, for a flow that mails nobody or only some. A customer may then get two mails, which is better than none.
- "At every run" is `pg_event_flow_box_sure()` ([[flow-mails-the-customer]]). A mail box behind a Condition, a Split, an approval or a Wait does not count: with such a flow a customer was told of a rise by nobody.
- Nor does a flow whose owner is disabled, out of the team or no longer staff: its boxes do not run.
- The panel's lines ask the same function; with a flow that mails only some and no profile they say that no e-mail tells the customer.

Tests: `tests/subscription_mails_language_test.php`, `tests/workspace_flow_mail_fields_test.php`, `tests/workspace_profile_start_events_test.php`.
