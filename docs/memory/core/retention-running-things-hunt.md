---
name: retention-running-things-hunt
description: Bug hunt (2027-01-01, #24243) of the retention rules met by things that still run: what was taken too early, a skip that never ended, one rule starving the others; clean, left
module: privacy_still_running, privacy_retention
---

## What was the area?
- The rules on orders, passive contacts, form records, conversations and site chats, each at its shortest term, met by what lives longer than that term. Tried on a sandbox (MariaDB, PHP 8.6): the real pass, then the same records three years later. Rows were mostly written by SQL.

## What was fixed (#24243)?
- Orders: one whose event, goods, access, proof or return period was still to come lost its buyer and address. So did the order of a PayPal recurring profile PayPal still charges.
- Passive contacts: a lifetime member, a buyer of three years' access, 700 reward points and a commission not paid went; so did who had an open quote, approval or waiting list place, or was written to yesterday.
- Forms: the team's own articles were deleted from the site once old; so were an application being judged and a ticket answered yesterday.
- Conversations: a snoozed or planned one.
- A gift card past its last day kept its person for good.
- Contacts ran alone while they had more records than a night takes; the Amazon orders (30 days at most) never had a turn.
- What holds each: `privacy-still-running.md`.

## How fast is it? (confirmed 1, 2027-01-01)
- With 100,000 contacts and 100,000 orders: the new questions take 0.6 ms a contact and 3.3 ms an order; a call of 5 s does about 200 contacts and 140 orders side by side.

## What read clean?
- On account or in instalments: an order without its invoice is held, and an invoice and its account are never touched. An order on a shared invoice: the same.
- A gift card for somebody else: its balance holds both. Commissions of an emptied order: they hang on the affiliate's code.
- Membership and folder access under the orders rule: they stand on the account. Site chats and carts: nothing later reads them.
- ERP account, held deposit, ERP quote, repeating invoice: kept whole when the contact goes.
- A pass cut off: what was done is no candidate any more, the rest is looked at again. Only the cut call's counts are missing from the audit line.
- Warranties, serial numbers, disputes, visit packages and licences: no record of these exists (a package is a gift card or store credit).

## What was left?
- Decisions: a newsletter reader who never buys; a course certificate checked by its code; a member's public advert that is still listed; a customer with a new order every two months, none of whose old orders is ever cleared; a conversation still open.
- An Amazon or TikTok Shop order sent in part is counted from its first parcels.
- A repeating plan counts from its first day only.
- Not tried: which rows a pass locks beside a working shop, MySQL, the PayPal profile's own call, a real crash in the middle of a pass, a Workspace task that names a contact in its text.

Tests: `tests/privacy_still_running_test.php`, `tests/privacy_retention_test.php`.

Related: docs/memory/core/privacy-still-running.md, docs/memory/core/privacy-retention-rules.md, docs/memory/commerce/instrument-shop-hunt.md
