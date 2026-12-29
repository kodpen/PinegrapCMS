---
name: log-line-language
description: The language of a text staff read later but a visitor's request writes (Site Log, order note, trail, Workspace post): pg_log_lang() or pg_staff_lang(), and the test that keeps it
module: lang, forms
---

## Which helper does a stored staff text take?
- A text is stored as it was worded, so it is worded for its reader at that moment. Plain `lang()` speaks the language of the page the visitor is on (`FRONTEND_LANGUAGE`, `pg_lang`).
- One line: `pg_log_lang(array('string' => …, 'vars' => …))`. Its values are worded before it is called: a value that is a `lang()` text, an amount, a date or a number written with separators needs `pg_staff_lang(function () { … })` round it or round the whole.
- Amounts that hold the panel's language themselves: `pg_order_log_money()` (base money) and `pg_order_complete_money_text()` (a new order's line and bell row). A mail the customer reads takes `pg_order_base_money_text()` instead.
- What another customer reads (the referrer's "Referral: order #…" on their store credit): `pg_site_lang()`. What the customer who sends the request reads later (points turned into credit): `pg_site_lang($build, true)`; plain `lang()` speaks the panel's language on a page in the site's own (#21540).
- Right as they are: a panel screen, a job, the installer, the external API, a marketplace, carrier or payment message. None of them has a page language.

## What was wrong until 2026-12-24 (PR #20021)?
- On an English shop with German pages these were written in German: "access denied to private page", "User viewed private page.", a refused shipping date, incomplete billing or shipping info at the checkout, "Order (#…) was marked paid automatically.", a contact linked to an ERP account, an e-document sent, the attachment of a deleted own comment, a file a customer sent, the first design opening the site.
- Why an e-mail did not go: `email()` worded it in the visitor's language, and it was kept in the Site Log, the Mail Queue and the bell. Now every reason, PHPMailer's own too, is in the panel's language; the mail itself keeps the customer's.
- A Workspace bell row a guest or a customer causes, the line of a call a guest ends, Pinegrap AI's suggestion after a customer's answer on the support page.
- Notes on a gift card (reward taken back) and an ERP ledger line ("… cancelled", "… - Gift Card").
- Bare English lines of bookings, form fees, surveys over WhatsApp and volunteers are translated now.

## Which amounts and dates were in the customer's language until PR #23412 (#23388)?
- Symptom: a shop with an English panel read "75,78 $" for an order placed on its German page, in the Site Log and the bell.
- Also: gift card shortfall (log and store e-mail), a cancelled order's "REFUND ACTION REQUIRED" lines, an unclear refund, referral and points taken back, live shipping rates and `ship_tos.packages`, a membership's new end, stock put back or given to waiting orders, a customer's maximum on the order's history, and the ERP's lines about receipts.

## What keeps it?
- `tests/staff_text_values_language_test.php` runs a new order's texts on a German page with an English panel, and refuses a money, date or number printer in the values of `pg_log_lang()` outside `pg_staff_lang()`. A variable filled earlier is not seen by it.
- `tests/visitor_log_language_test.php` reads every root script without `validate_user()` and a list of modules, and refuses `lang()`, bare English or a variable filled with `lang()` in `log_activity()`. A module a visitor's request starts to log from is added to `visitor_log_language_files()`; a panel function in one goes to `visitor_log_language_allowed()` with its reason.
- How a hunt is done: in a throwaway copy, `lang()` puts a mark before every text it takes from the page's language and `db()` / `db_q()` log each INSERT or UPDATE that holds the mark, with its trace; then walk the site under `/de/`.

Related: docs/memory/core/stored-names-language.md, docs/memory/core/reader-language.md, docs/memory/ui/site-log-paging.md
