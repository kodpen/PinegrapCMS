---
name: reader-language
description: The language a text somebody else reads is written in: pg_site_lang() outside the panel, pg_order_mail_lang() for an order's customer, pg_staff_lang() for staff; the 2026-12-23 hunt
module: lang, mail
---

## Does each member of staff have a panel language?
- No. `config.software_language` is one language for the whole panel, its bell, alerts, digest, reports and exports; a language per user needs a column and is not in the language work (`software-languages.md`). Two languages meet between the panel, the site's source language and the page a visitor reads.

## Which holder does a text take?
- The rule: the reader's language, never that of the request that sends it. A member of staff, the job or another visitor may be sending.
- Staff read it (a Workspace line or task, the bell, a coordinator's e-mail): `pg_staff_lang($build)`, one line `pg_log_lang()`; a text stored for the bell is worded then, so it is held when it is written.
- Somebody outside whose language is not known (a comment's watcher, a survey's customer, the asker of a product question, a volunteer): `pg_site_lang($build)` (`includes/fn/lang.php`), the site's source language.
- The same, where the request may be the reader's own (a queue number just taken): `pg_site_lang($build, true)` keeps the language of the translated page they are on.
- The customer of a placed order: `pg_order_mail_lang($order, $build)` (`includes/fn/mail.php`), the checkout's language from `orders.legal_acceptance`, else the source language.
- The names of months and days are worded with the text: build a date inside the holder, not before it.
- A page drawn for an e-mail goes through `pg_staff_lang()`: a page in the source language takes its software words from the panel's language, as on the site.

## What did the hunt fix (2026-12-23)?
- On a sandbox with a Turkish panel, a German site and a visitor on the English pages, these came in the sender's language:
- The comment e-mails to watchers and to a record's submitter; a low survey score's follow-up task and channel line; a survey's "Reminder:", scale ends and standard question; the bell's "New site chat message"; volunteers' and coordinators' e-mails.
- The answer to a product question; the queue's notices; store credit's source and last day, and the mail of a cancelled order's refund given as store credit.
- `_pg_volunteer_mail()` takes a builder, never a finished text, so a caller cannot word it too early.
- Tests: `tests/reader_language_test.php`.

## What read clean?
- Bell rows (records and keys, worded when read), ERP notices, operation alerts, the daily digest and the job's staff e-mails: the job has no page language, so they take the panel's.
- Form reply, back in stock, a moved event, the receipt from a payment message.

## Which language does a cancelled order's or a return's e-mail speak?
- The cancellation (`_send_order_cancellation_email()`) and the four return e-mails (`pg_return_send_request_mail()`, `…_decision_mail()`, `…_label_mail()`, `…_refund_mail()`): `pg_order_mail_lang()`, the order's own language. Subject, reasons, carrier, amounts and the products' names (`pg_return_mail_lines()`) are worded inside it.
- An order that keeps no language (an old one, one made in the panel, through the Site API or at the counter): the site's source language.
- A return the customer asks for on the site (`order_returns.source` `customer`): its request e-mail goes through `pg_site_lang($build, true)`, the page they asked from. One recorded by staff or an application takes the order's.
- The cancellation reads `legal_acceptance` itself: its caller's row does not carry it.
- Before (#18827) all five came in the language of the request that sent them, Turkish from a Turkish panel for an order placed in English.

## What was left?
- A language kept per form sender, booking or member would need a column.
