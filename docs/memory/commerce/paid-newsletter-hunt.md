---
name: paid-newsletter-hunt
description: Bug hunt of a paid newsletter with a members' archive (2026-12-28, #23040): access, paying list, campaign, public faces; the export now names folder access; what read clean, what was left
module: privacy_export
---

## What was walked?
- One writer's newsletter on a sandbox with a stand-in payment driver and a moved clock: free on Mondays, for paying readers on Thursdays, the archive in a private folder. A monthly product (31 days of access), a yearly one (366) and a one-off year (365), each joining the group of paying readers.

## What was fixed?
- The export of one person's data left out the private folders their account opens and the last day of that access: the section "Private Content Access" (`private_access`) names them ([[personal-data-export]]).

## What read clean?
- Renewals, a card that fails (retries after 1, 3 and 7 days, then ended), the access end after them, cancelling at the period's end, a renewal or a first order cancelled, the order again of a reader whose subscription ended.
- A one-off year bought beside a running yearly subscription: its days come after the running end, and the next renewal adds its own after both.
- An account's new address: the next renewal order carries it.
- The post for a guest, an AI crawler and an ended reader: post list, feed, sitemap, site search, `llms.txt`, the Markdown and print forms, the share tags. A guest is sent to sign in and comes back, an ended reader reads the day it ended and where to buy again.
- A paid page moved to a public folder and back: the page and `sitemap.xml` follow at once. An assistant's proposal to open one is refused; a person moves it on the page's screen.
- The paying list filled by the rule "Subscription is active": it leaves out an ended and a past due reader, and a commercial campaign to it leaves out who unsubscribed. The subscription goes on without the mails.
- Subscriptions, Orders and the order report agree with each other for the month.
- Erasure with a running subscription: it ends, its card and account are cleared, sign-in, contact, group, account and folder access go, the orders stay without the person. The screen names what still holds the name: the accepted contracts and the site log.

## What is known and stays?
- A reader stays in the product's contact group after the subscription ended until staff take them out; a list of those who pay now is a group filled by the rule above ([[access-opens-when-paid]]).
- No coupon over several renewals, no monthly from yearly inside the period, no days counted back, no gift other than a gift card, no figures of opened mails.
- A picture of a private folder in a campaign is not seen by the mail's reader, and the campaign screen does not say so: a missing notice, not built.

## What was not walked?
- The confirmation mail of the free letter (`core/newsletter-hunt.md`), a firm's ten readers on one order (known: the days go to one account), real payment services and a real mailbox.

Tests: `tests/privacy_export_test.php`.
