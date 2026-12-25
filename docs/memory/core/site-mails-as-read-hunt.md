---
name: site-mails-as-read-hunt
description: The bug hunt of the site's e-mails as readers see them (2026-12-23): cookie notice in mails, phone width, empty form subject, missing sender name; what read clean
---

## Which area was hunted?
- The e-mails the site itself sends, sent to a local catcher and read at 390 and 700 px, as the plain-text part and by sender, subject and first line.

## Why does a page built for an e-mail need `pg_consent_without_notice()`?
- `get_page_content()` adds the cookie notice unless it draws an e-mail, and some mails build their page as a visitor's page: the affiliate applicant's confirmation, the staff notices of a registration and a membership. The notice lay over the message and its cookie list filled the text part.
- `pg_consent_without_notice($build)` (`includes/fn/consent.php`) makes `pg_consent_inject()` add nothing while the builder runs. `pg_staff_lang()` runs every staff notice's builder in it; another mail that builds a page wraps its own builder.

## What else was fixed?
- The satisfaction survey's 0 to 10 buttons stood in one table row, 470 px wide: 9 and 10 were out of sight on a phone. They are inline blocks parted by spaces and wrap.
- The firewall's ban notice was as wide as the longest refused request address; the address breaks now.
- A form's e-mail with an empty subject (left empty, or only fields the sender left empty) goes out with the form's name: `pg_cf_form_mail_subject()`, on every path that sends one (`mail-single-sends.md`).
- Volunteer, review, privacy request, EU VAT rate and store zone mails had no `from_name`, so a list of mails showed the bare address. `tests/site_mails_as_read_hunt_test.php` refuses a new `email()` call without one.

## What read clean?
- ERP invoice, quote, purchase order, reconciliation; back in stock, event place and tickets; returns; referral; operation alerts; order cancellation; affiliate welcome; the starter site's e-mail pages (the e-gift card page is 489 px wide at 390, its own content table).
- The daily digest is a Workspace message, not an e-mail. Cart reminder, review request, subscription and shipped mails are campaign profiles with the shop's own texts.
