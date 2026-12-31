---
name: workspace-flows-email-record-fields
description: Flow e-mail box's ^^fields^^ built at send from the run's record (a subscription's, the two links), "Add value" group, the not-due line, how a family adds its own file
module: events
---

## Which fields does an e-mail box build at send?
- In a run one of the five subscription starts began (`ws_flow_mail_families()`): every field the campaign profile of that action has, by the profile's own functions, from the subscription as it stands when the box runs, so also after a Wait box. Dates and amounts are in the language of the subscription's orders.
- After a price change or a change: `workspace-flows-subscription-change.md`.
- They go before a start value of the same name. They are the mail's alone: never an event, a start value, a `{{…}}` value of another box or a webhook.
- `ws_flow_mail_family()` (`includes/workspace/flow_mail_fields.php`), called by `ws_flow_mail_campaign_action()`; filled in `ws_scheduled_do()`.
- A run "An order is ready to be reviewed" started has the review links: [[workspace-flows-review-due-start]].

## Who gets the two links?
- `subscription_card_url` and `subscription_confirm_url` open the customer's payment without a sign-in. `ws_flow_mail_subscription_links()` gives them only in a `subscription.failed` run, to the record's person, with no BCC; else empty, so `[[…||…]]` takes its else part.
- The card link while the subscription is active, past due or paused; the confirm link while its newest event is `confirm_needed` (`pg_subscription_customer_confirm_url()`).
- A link is never filled in the subject: the run keeps the subject it sent (`link` on the field, `ws_flow_mail_subject_fields()`).
- `subscription_card_reason` is put at the body's end when the text leaves it out, as a profile does. It has something to say only after a Wait: `card_unknown` itself starts no flow.

## Who is written to?
- The account's address as it is now, else the contact's, else that of the order the subscription began with (`ws_flow_mail_subscription_person()`), as a profile does. Before #23797 a renewal's flow wrote to the renewal order's billing address.

## When does nothing go?
- The subscription or its first order is gone, or the flow's owner may not read that order: a mail to the record's person does not go. The box settles done with `sent` 0 and the reason, and the run goes on. "Try" on a chosen run says the same line.
- To a typed address or a contact group the mail goes as before, the fields empty; `order_number` keeps the event's own value.
- The frame does not decide this: a family says in its build function whom its "not due" holds for (`$to['person']`).

## What does the editor show?
- "Add value" in the e-mail's subject and text has a group named after the start's event (`mailFieldsName()`; the box's own name heads the start values, and the chips keep it), "read as the e-mail is sent" (`mail_fields` of `ws_flow_js_config()`, `mailFields()` in workspace_flow.js). A pick types `^^name^^`. The words are the profile form's (`pg_email_campaign_profile_subscription_fields()`).

## How does another family add its fields?
- A file `includes/workspace/flow_mail_fields_<family>.php` with a build and a words function, a line per event in `ws_flow_mail_families()`, its `require_once` in `includes/workspace/bootstrap.php`. Nothing in `scheduled.php`, `steps.php` or `workspace_flow.js` changes.
- A field that opens something for its holder gets `'link' => true` and is empty unless `$to['person']` and not `$to['copied']`.
- A cart and store credit have theirs: [[workspace-flows-cart-credit-starts]]. The seven starts it may be for: [[workspace-flows-mail-starts]].

Tests: `tests/workspace_flow_mail_fields_test.php` (the box really run, `tests/helpers/flow_mail_fields_run.php`).
