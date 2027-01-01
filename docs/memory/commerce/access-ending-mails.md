---
name: access-ending-mails
description: "Access Ends Soon" campaign profile action (access_ending): the e-mail before the last day of folder access an order gave, who gets it, when, once per end date, its fields and link
module: access_ending_mails
---

## Which mail tells a buyer that bought access ends?
- The campaign profile action `access_ending`, "Access Ends Soon" (Campaign Profiles), sent from `job.php` by `pg_access_ending_mails_run()`. No enabled profile, no mail of this action; the same pass also starts live flows ([[workspace-flows-access-ending-start]]). `membership_job.php` warns of memberships only, and leaves subscribers out by the same rule (`membership-warning-subscribers.md`).
- Architect (2026-12-24): one more automatic e-mail, a notice about what the person bought (transactional), so it goes to every buyer; a text with an offer in it is to be marked commercial.

## How many days before does it go?
- The profile's own length and unit, counted back from the start of the last day (00:00), then moved to the profile's send time while that is still within the last day. Two profiles with 14 and 3 days send two mails.
- The schedule is stored as `after` / `action` like the other actions; the form, the list and the API text say "before the last day".

## Who gets it?
- The account whose folder row a purchase wrote: a view right with an end date, and an order of that account that sold the folder. An edit right, a row staff gave, a disabled account, access held longer another way, and an account whose active subscription renews that access (a product that opens the folder or one above it, `pg_access_ending_grants_sql()`; before #22977 the folder itself only, so a subscriber to the parent was told their access ends) get none.
- A date staff moved on a bought row reads as the purchase's: only a column could tell them apart. Comparing with the days the order sold was rejected, as access that waited for a confirmation starts later than the order date.
- Architect (2026-12-31): a subscription counts while it is `active` or `past_due` (`pg_access_ending_subscription_runs_sql()`), whatever its next charge day; a late payment has its own mail.

## How does it go once, with no column for a mark?
- As the store credit notice (`store-credit-mails.md`): the pass time in `config_text` (`access_ending_mails_at`), claimed before anything is sent. A renewal moves the end date, so its own moment comes later and it is told anew.
- Making a profile's length longer does not catch up people whose new moment is already past.
- It waits in maintenance mode and while the shop is off (`access_ending_notice`), without moving the pass time.

## Which fields, and where does the link lead?
- `^^access_product^^`, `^^access_last_day^^` (the reader's date format), `^^access_buy_url^^`, `^^access_name^^`. A `[[…]]` sentence is left out when its field is empty.
- The link puts the same product into the cart while it is on sale, else opens the order in the order history, where "Buy it again" says what is possible; with no way to buy it is empty.
- The cart link lives 30 days; opened later (a notice of more than 30 days) it leads to the order history.
- Architect (2027-01-01): an account with a paused subscription to the product gets no cart link but the second way, as `reorder.php` signs nobody in and the order would start a second subscription unsaid (`pg_subscription_running_names()`; [[customer-rhythm-reorder-link]]; #24024). One changed to another product counts for every product it was sold or charged with, under its name now (#24083).

## In which language?
- The language of the last order that sold the access (`pg_order_mail_lang()`): product name, date, the system's lines, a page's stored translations and links, and the subject and plain-text body once they are translated under "Automatic e-mails" on the Translations screen (`docs/memory/core/translation-automatic-mails.md`). A text without a translation goes out as the shop wrote it.
