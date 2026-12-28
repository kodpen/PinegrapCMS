---
name: customer-mails-every-pack
description: Why a customer's e-mail had an English subject on a German, Spanish or French site: its words stood in the Turkish pack alone; which mails every shipped pack must hold, and the test that asks
module: order_paid_mail, membership_activation, calendar_event_notice, calendar_event_back
---

## Why was a payment e-mail English for a German buyer?
- The e-mail was built in the order's language (`pg_order_mail_lang()`), subject and body alike. Its words stood in the Turkish pack alone, and `lang()` prints the English of a key a pack lacks (#20084).
- A PR adds its Turkish; German, Spanish and French wait for a top-up ([[lang-pack-translating]]). On a panel screen that is a passing gap. A customer's e-mail goes out once and stays as it was sent.

## Which e-mails had the same gap?
- The membership request and its confirmation, a changed, cancelled or restored event date, the booking confirmation of a design template, the note of a card not charged yet, the return address, a quote past its day, the overdue letter's line of unmatched money, the answer to an erasure request.
- Their texts stand in `de`, `es` and `fr` now.

## Which page is asked the same?
- `withdraw.php`, where a buyer withdraws from an order: its page, its refusals, the reasons of goods without the right, the receipt and the refusal mail. Its refusals and reasons were English inside a German page until #22442.

## What does a new customer e-mail need?
- Its texts in every shipped pack in the same PR: `php tools/tr_add.php --lang=<code> --from=<file.json>`.
- Its builder's name in `customer_mails_every_pack_builders()` (`tests/customer_mails_every_pack_test.php`). The test reads each `lang()` text of the named builders and asks every pack of `pg_software_language_catalog()`.
- A builder of a shop's own site language outside the shipped packs (Italian) is not asked: its wording is the site's own translation.

## What was left?
- `confirm_membership.php`, the page the membership e-mail opens, has English lines in the three languages until the next top-up.

Related: docs/memory/core/outside-mails-language.md, docs/memory/core/reader-language.md, docs/memory/core/lang-pack-translating.md, docs/memory/commerce/order-paid-mail.md
