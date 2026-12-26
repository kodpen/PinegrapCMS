---
name: log-line-language
description: The language of a text staff read later but a visitor's request writes (Site Log, order note, trail, Workspace post): pg_log_lang() or pg_staff_lang(), and the test that keeps it
module: lang, forms
---

## Which helper does a stored staff text take?
- A text is stored as it was worded, so it is worded for its reader at that moment. Plain `lang()` speaks the language of the page the visitor is on (`FRONTEND_LANGUAGE`, `pg_lang`).
- One line: `pg_log_lang(array('string' => …, 'vars' => …))`. Its values are worded before it is called: a value that is a `lang()` text itself needs `pg_staff_lang(function () { … })` round the whole.
- What another customer reads (the referrer's "Referral: order #…" on their store credit): `pg_site_lang()`. What the customer who sends the request reads later (points turned into credit): `pg_site_lang($build, true)`; plain `lang()` speaks the panel's language on a page in the site's own (#21540).
- Right as they are: a panel screen, a job, the installer, the external API, a marketplace, carrier or payment message. None of them has a page language.

## What was wrong until 2026-12-24 (PR #20021)?
- On an English shop with German pages these were written in German: "access denied to private page", "User viewed private page.", a refused shipping date, incomplete billing or shipping info at the checkout, "Order (#…) was marked paid automatically.", a contact linked to an ERP account, an e-document sent, the attachment of a deleted own comment, a file a customer sent, the first design opening the site.
- Why an e-mail did not go: `email()` worded it in the visitor's language, and it was kept in the Site Log, the Mail Queue and the bell. Now every reason, PHPMailer's own too, is in the panel's language; the mail itself keeps the customer's.
- A Workspace bell row a guest or a customer causes, the line of a call a guest ends, Pinegrap AI's suggestion after a customer's answer on the support page.
- Notes on a gift card (reward taken back) and an ERP ledger line ("… cancelled", "… - Gift Card").
- Bare English lines of bookings, form fees, surveys over WhatsApp and volunteers are translated now.

## What keeps it?
- `tests/visitor_log_language_test.php` reads every root script without `validate_user()` and a list of modules, and refuses `lang()`, bare English or a variable filled with `lang()` in `log_activity()`. A module a visitor's request starts to log from is added to `visitor_log_language_files()`; a panel function in one goes to `visitor_log_language_allowed()` with its reason.
- How a hunt is done: in a throwaway copy, `lang()` puts a mark before every text it takes from the page's language and `db()` / `db_q()` log each INSERT or UPDATE that holds the mark, with its trace; then walk the site under `/de/`.

## What did PR #20014 move?
- `pg_fs_hold_submission()`, access denied on a submitted form's page (`get_form_item_view.php`), a form's WhatsApp message that was not queued, a member's own comment deleted. The test holds them to the rule as every other function.

Related: docs/memory/core/reader-language.md, docs/memory/ui/site-log-paging.md
