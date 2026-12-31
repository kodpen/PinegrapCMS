---
name: profile-actions-flow-starts-events
description: Plan PF, the seven events: its name, the place that announces each, its key, its start values, who is written to, the lines of the start box, the days of access.ending
---

## What holds for all seven?
- Announced beside the action's call of `create_auto_email_campaigns()`, with `pg_event_record()`, on demand: only while a live flow waits for it (`pg_event_workspace_on_demand()`). The profile's call stays as it is.
- A pass or a scan that today runs only with an enabled profile runs also while a live flow waits (`pg_event_workspace_waiting_rules()`).
- The event carries a key and the run's start key is that key (`ws_flow_anchor_start_key()` takes a given one), so a record starts a flow once however often the place is reached.
- Start values are ids and plain facts for a Condition box: no text made for the customer, no link.
- Right: the one its family's events ask in `ws_events_catalog()`.

## Which events?
- `subscription.price_changed`: `pg_subscription_mail_send()`, a written `price_notice` event. Key: that event's id. Values as `subscription.failed`, with `new_amount` and `new_amount_date`.
- `subscription.updated`: the same place, `changed` and `charge_moved`. Key: the event's id.
- `order.product_ordered`: `pg_order_complete_line_campaigns()`, one a line. Key: order and product. Values: the order's, `product_id`, `product_name`, `quantity`. A flow for one product is a Condition on `{{trigger.product_id}}`.
- `order.review_due`: `pg_review_request_start()`, where it asks the profiles. Key: the order, so two parcels of one order start one run.
- `order.abandoned`: the scan of `job.php`. Key: the order. The scan's rules stay: six hours to a week old, a contact with an address, active lines, places not lapsed, no later order.
- `credit.expiring`: `pg_credit_mails_run()`, `PG_CREDIT_EXPIRING_DAYS` before the end. Key: the card and its end. Values as `credit.issued`.
- `access.ending`: `pg_access_ending_mails_run()`. Key: account, folder, last day and the days. Values: `user_id`, `folder_id`, `folder_name`, `last_day`, `days_before`, `order_id`.

## What did the campaign rows hold that a flow has not?
- "Once an order" for a review request and a left cart: the key.
- "One left-cart e-mail a customer a week": before it announces, the scan reads whether a run `order.abandoned` started for the same contact began in the last seven days; a profile's campaign counts as before.
- A campaign withdrawn while it waits (an order cancelled, a parcel corrected or returned): the e-mail box's not-due check at send (`profile-actions-flow-starts-mail.md`).

## How does access.ending know its day?
- The start box has "Days before the last day": a number, 1 to 90, 7 at first, drawn as the Days field of the start "When a customer stops ordering", kept in the box's settings and its anchor's rule.
- The pass reads the days of the live boxes, works out the moment for each as for a profile (`pg_access_ending_rows()`, `pg_access_ending_due()`, the box's days as the schedule) and announces with `days_before`; a box starts only on its own number.
- A send time is a Wait box to a time of day after the start.

## Who is written to?
- As the profile writes: a subscription's account address first, else its first order's billing address; a card's and an access's account; an order's contact, else its billing address. `ws_flow_mail_person_source()` learns the new events.
- Today a `subscription.*` run has a person only when the account has a contact (`ws_events_record_of()`); PF1 widens it for the family.
- The rule of `pg_email_campaign_account_disabled()` holds for the left cart, the review request and the credit.

## Which lines does the start box's list gain?
- In the family's group, worded as its neighbours: "A cart is left", "An order is ready to be reviewed", "A product is ordered", "Store credit ends soon", "Bought access ends soon", "A subscription's price changes", "A subscription is changed".
