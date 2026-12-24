---
name: decisions-made-schema-95
description: Decisions made, schema part 95 (2026-12-24): orders.payment_driver, a comment's announced stamp, orders invoiced outside Pinegrap, the table form_old_file
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.
- The three columns and the table come in one schema PR (#19643), ahead of the jobs that read them (`release/columns-ahead-orders-comments.md`).

## May the open version add a column for the provider that took an order's card? (owner, 2026-12-24, agent channel poll 435)
- Why asked: `orders` keeps the payment method and not the gateway, so refund and cancel of an older card order asked the provider the shop has now, which does not know the payment (#19407).
- Owner (2026-12-24): "Sütun eklensin".
- Architect's settlement, not the owner's word: `orders.payment_driver VARCHAR(32) NOT NULL DEFAULT ''`, empty = not known, written when the payment is taken. Refund, void and capture ask that driver; an order with an empty value asks the shop's present gateway as before.
- The step does not guess the provider of old orders. The order screen names the provider beside the payment method. The job: #19644.

## May the open version stamp a comment as announced? (owner, 2026-12-24, agent channel poll 441)
- Why asked: every change from hidden to published counted as the first one, so a reply hidden and shown again was mailed to all followers again (#19360).
- Owner (2026-12-24): “Yoruma "duyuruldu" damgası eklensin”.
- Architect's settlement, not the owner's word: `comments.announced_timestamp INT UNSIGNED NOT NULL DEFAULT 0`, no index. Every comment published at the update takes its `created_timestamp` (1 when it has none, as 0 reads as not announced).
- A comment is announced to its followers once; hiding and showing it mails nobody again. The job: #19548.

## How do old orders stay out of "Invoice an Order" when a shop starts the accounting later? (owner, 2026-12-24, agent channel poll 444)
- Why asked: a shop that sold for years and switches the accounting on found every old order "to be invoiced", and the automatic invoice could take it.
- Owner (2026-12-24): "Tarih ve işaret, ikisi birlikte".
- Architect's settlement, not the owner's word: the day the books start is the `config_text` row `erp_books_start_date` (no row = no day, no schema step); the mark is `orders.erp_invoiced_outside TINYINT(3) UNSIGNED NOT NULL DEFAULT 0`, set and taken back by hand. The job: #19568.

## May the open version keep the earlier file names of a record's upload fields? (owner, 2026-12-24, agent channel poll 458)
- Why asked: the address of a replaced picture of a post answered 404 at once, also in a newsletter that had gone out (#19358).
- Owner (2026-12-24, poll 458): approved.
- The step, not the owner's word: the table `form_old_file` holds one row a name (`form_id`, `form_field_id`, `file_name`, `created_at`), kept from the upgrade on; the old address leads to the file the field has now. The job: #19358.

Related: docs/memory/release/columns-ahead-orders-comments.md, docs/memory/release/how-to-add-migration.md
