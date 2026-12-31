---
name: subscriptions-change-mail
description: The mail after a subscription's goods are changed: campaign profile action subscription_updated ("Subscription Changed"), sent once the lock is let go, which amount it names
module: subscription_change
---

## Which mail does a change send?
- The campaign profile action `subscription_updated`, "Subscription Changed" in the profile form (owner, 2026-12-28: `decisions-made-schema-136.md`). No profile and no flow that mails the customer (`workspace/workspace-flows-subscription-change.md`), no mail: the page and My Account say the same without it (`subscriptions-change.md`).
- Sent by `pg_subscription_change_set()` through `$io['mail']` (`pg_subscription_mail_send()` with the event `changed`), after the renewal's lock is let go and only for a written event. A refused or an unchanged one sends nothing; a change of the answers alone does.
- It also tells of a customer's skip that the shop takes back (`subscriptions-skip.md`): the event `charge_moved`, its sentence in `^^subscription_change_reason^^`, put at the end of a text that leaves it out.

## What does it name?
- `^^subscription_product^^`, `^^subscription_quantity^^`, `^^subscription_amount^^` and `^^subscription_next_date^^` are the new ones. The amount is what is charged on that date (`pg_subscription_change_due()`): an increase told before stays told when only the answers change, so its amount is named. A rise that a change by the shop brings is named with its day, after every amount told before that still comes (`subscriptions-change-shop.md`).

## Does it need a migration step?
- No: `email_campaign_profiles.action` and `email_campaigns.action` are VARCHAR(40) (`decisions-made-schema-96.md`). A new action goes into every list that names them: the form's two lists, `campaign_profile_start.php` (its kind), `campaign_profile_switch.php` (its name), `mail.php` (its log name), three enums of `includes/api/schema.php`, the form's switch in `backend.src.js`.

## Does it go out as a webhook?
- Not here: `pg_subscription_webhook_event('changed')` is ''.

Related: docs/memory/commerce/subscriptions-change-shop.md, docs/memory/commerce/subscriptions-mails.md, docs/memory/commerce/subscriptions-change.md
