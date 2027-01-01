---
name: subscriptions-skip-ends-access
description: The folder access or membership a subscription gives that ends before the next charge after a skip (#23990): the sentence, where it stands, when there is none, the bulk skip
module: subscription_skip_ends
---

## What is told when a skip leaves days without access?
- Architect (2026-12-31): no mail and no flow start: the link of "Access Ends Soon" buys the product again, a second subscription beside the skipped one. The question before the skip names everything the subscription gives by days that ends before the next charge, folder access and membership alike, and the new date carries the sentence for as long as the gap lasts. Nothing ends: no sentence. Worked out from the dates, no column.
- "The access that comes with this subscription ends on … and opens again with the next delivery."; "ended on" once the day has gone by. The folder is not named: customers never read folder names.
- The shop reads the same sentence, and "No e-mail tells the customer: please tell them yourself." in place of "The customer is not e-mailed."
- Before (#23990) neither the skip nor any mail said it: an active subscription counts as renewing the access whatever its next charge day (`access-ending-mails.md`).

- A folder given without days ends on the day left out (`subscription-skipped-month-closes.md`); before the skip that day is worked out (`pg_subscription_folder_access_skip_until()`), afterwards it stands on the right.

## Where does it stand?
- The question: `pg_subscription_skip_question()` (My Account), `pg_subscription_skip_shop_question()` (Subscriptions screen, the card of an assistant's proposal). The API gives no text but the folder's last day: `access_ends_date`, in the dry run of a skip and while the skip stands.
- Beside the new date while the skip stands and the subscription is active or its payment is due: My Account's "Next charge" and the Subscriptions screen's (`pg_subscription_skip_ends_beside()`).
- A change of the goods keeps the next charge, and no screen types a date. A resume after the charge day passed leaves a gap up to the next date of the series too: `subscriptions-resume-says-gap.md`.

## When is nothing said?
- The access or membership lasts to the day of the charge or longer: another purchase, a right without an end, an edit right, a right on a folder above, a lifetime membership. The rule is the one of the access mails, read for many rows at once through `pg_order_access_folder_given()`.
- Another running subscription, or a recurring profile at the payment service, renews the same in time. One charged after the end but before this one leaves a gap up to its own day.
- A folder that is not private, a staff account, a product that gives nothing.
- After a change of product: what no charge of the subscription gave yet. Before #24083 the end of an old purchase was named as "the access that comes with this subscription".

## And when the product was changed before the skip?
- The product renewed now opens the access again, by days or without an end; what ends is what the charges so far gave (`pg_subscription_skip_ends_gave()`, asked for changed subscriptions alone). Before #24083 a change to a product without days said nothing of the gap.

## What does "Skip or change for a product" say?
- How many customers have such an end, and that the shop tells them; the finished run's list has the sentence in each one's Details. Two subscriptions of one customer do not renew for each other there, as both are skipped (`$together`).
- 3,002 rows in 75 ms on a sandbox; the number of queries grows with the folders, not with the rows; a folder without days that the customer also bought another way adds a few for each such row.

Tests: `tests/subscription_skip_ends_test.php`.

Related: docs/memory/commerce/subscriptions-skip.md, docs/memory/commerce/subscriptions-bulk.md, docs/memory/commerce/access-ending-mails.md
