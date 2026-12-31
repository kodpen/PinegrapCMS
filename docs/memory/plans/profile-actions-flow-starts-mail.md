---
name: profile-actions-flow-starts-mail
description: Plan PF, the e-mail box: an action's fields built at send from the run's record, the two subscription links, the not-due line, what never leaves the box, the converter, the doors
---

## What does the e-mail box fill?
- For a run one of the events below started: every `^^field^^` the profile form lists for the action (`includes/forms/email_campaign_profile_form.php`), by the functions the profile's call uses. One list a family, so a text written for a profile reads the same in a flow.
- Built in `ws_flow_mail_campaign_action()` beside `withdrawal_url`, inside the person's language (`ws_flow_mail_in_language()`), from the record as it stands at send, for every e-mail box of the run, one after a Wait too. A start value of the same name loses.
- Families: `subscription.*` (`pg_subscription_mail_fields()`, the price and change fields, `subscription_card_reason`); `credit.issued`, `.expiring`, `.expired` (`pg_credit_mail_content()`); `access.ending` (`pg_access_ending_content()`); `order.review_due` (`pg_review_request_fields()`); `order.abandoned` (what `email_campaign_job.php` adds for a left cart). `order.product_ordered` has none of its own.

## The two links?
- `^^subscription_card_url^^`: `pg_subscription_card_url()` in a run `subscription.failed` started, as the profile gives it.
- `^^subscription_confirm_url^^`: only while the subscription's newest event is `confirm_needed`; read from that event at send, so a box after a Wait gives the link in force or none (`commerce/subscriptions-confirm-link.md`).
- Both are empty elsewhere, so a `[[…||…]]` block takes its else part (`commerce/subscriptions-mails.md`).

## What never leaves the box?
- These fields are no start values: not in `ws_events_in`, a webhook, a `{{…}}` value, a Condition, another box, the run's stored values or its export. The run keeps the sent subject as today.
- Test: after a `confirm_needed` run the link's text is in the mail alone.

## When is nothing sent?
- A family's builder may answer "not due" with a sentence: the box sends nothing, the run goes on and says the sentence, as the marketplace buyer's line does.
- Left cart: ordered meanwhile, emptied, places lapsed. Review request: nothing left to review, reviews off. Credit: the card closed or empty. Access: longer by a new purchase, held by another right, renewed by a subscription. Each asks the check its pass or its send has today.

## What does the editor show?
- "Add value" in the e-mail box gains a group named after the start, its rows the fields with the profile form's meanings, read from the same functions. No new control; a flow with another start shows no such group.

## What does the converter read? (PF6)
- `pg_profile_flow_event()` gains the seven; `pg_profile_flow_fields_missing()` counts a family's fields as filled, so a subscription or credit profile that stayed for such a field converts too.
- A profile's delay is a Wait box; `access_ending`'s "before the last day" is the box's days, over 90 the chain stays.
- A site converts through a new update step that marks a conversion due (`core/campaign-profile-switch-mark.md`); a chain still converts whole or stays whole.

## What are the doors? (PF7)
- The quick setup's ready recipes gain the seven (`ui/messages-area-automatic-tab.md`): the start, a Wait where a new profile of the action had a delay (`core/campaign-profile-start-by-action.md`), an e-mail box with a first text that uses the family's fields.
- A warning that says an e-mail is not set up and links to My Campaign Profiles leads to its e-mail's recipe on a site with no profile left: `subscription_customer_price.php`, `order_ship_mark.php`, `view_orders.php`, and what a search for `view_email_campaign_profiles.php` finds outside the profile screens.
