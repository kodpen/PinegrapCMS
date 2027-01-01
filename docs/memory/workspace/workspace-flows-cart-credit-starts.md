---
name: workspace-flows-cart-credit-starts
description: Flow starts "A cart is left" (order.abandoned) and "Store credit ends soon" (credit.expiring): who announces them, one cart a customer a week, the fields the e-mail box builds, when nothing is sent
module: cart_left_flow, store_credit_events
---

## What announces them?
- "A cart is left": the abandoned-order pass of `job.php` (`pg_cart_left_flow_announce()`), beside `create_auto_email_campaigns()`. "Store credit ends soon": `pg_credit_mails_run()`, 14 days before the card's end (`pg_credit_expiring_announce()`). Only while an active flow waits; the cart pass then runs with no campaign profile too.
- `_key`: the order's id; `<card id>:<expires_at>`, so a card given a later end is told again.
- The cart's values are `id`, `order_number` (empty) and `found_at`; the card's those of `credit.issued`.

## How is it one left cart a customer a week?
- `pg_cart_left_flow_rows()`: one query a pass reads the carts told within seven days, from the runs (`ws_flow_runs.start_key`) and from `ws_events_in`, so a start that waits its turn counts too. The customer is known by contact and by address.
- A profile's reminder of the last week holds a flow back as it holds the profile. A flow's run does not hold the profile back: with both on, the customer gets both e-mails.
- A cart left by an earlier holder of a contact number is told to nobody and holds back only itself (`core/contact-holders.md`).

## What does it cost?
- A pass that tells nothing new makes three queries (profile, carts, the week), whether it finds 1 cart or 40 of one customer; with nothing waiting, no cart is read. A cart whose customer ordered since is asked again each tick, as for a profile.
- The week's query over 200,000 runs and 100,000 events: 0.7 s on MariaDB 10.11; it reads both tables whole, as neither has an index for it.

## Which fields does the e-mail box build?
- Cart (`flow_mail_fields_cart.php`): `order_reference_code`, `action_date_and_time`. The code opens the cart: only in the customer's own mail with no BCC, never in the subject.
- Store credit issued, ending soon, ended (`flow_mail_fields_credit.php`): the eight of the campaign profile; `credit_account_url` as the code above.
- It goes to the cart's contact, or to the card's account, one without a contact too when the flow's owner has the shop's right (before #23958 such a customer got nothing).

## When does nothing go to the customer?
- Cart: ordered or gone, nothing in it can be ordered now, places lapsed, another order since, its reminder cancelled (also [[staff-filled-cart]]), the account disabled. Card ending soon: spent, taken back or ended, the account disabled. The box says why, `sent` 0, and the run goes on.
- A typed address or a contact group gets the mail all the same, these fields empty.
- An SMS or WhatsApp box to the record's person asks the same, in every family (#24108); a left cart's number is the one typed in the cart, else the contact's mobile.

Tests: `tests/cart_left_flow_test.php` (the pass really run), `tests/workspace_flow_mail_fields_shop_test.php`. Related: [[workspace-flows-mail-starts]], [[workspace-flows-email-record-fields]].
