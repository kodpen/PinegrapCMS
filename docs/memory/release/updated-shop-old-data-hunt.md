---
name: updated-shop-old-data-hunt
description: Bug hunt of a running shop of 2026.4.10 with its own old data after the update to 2026.11.0 (read clean): how the old site was filled, what was compared, which differences are meant, false leads
---

## Do the old rows of an updated shop still mean and show the same?
- Yes, as far as compared (2026-12-28, sandbox, made-up data): no fault found, nothing fixed. The update's shape and runner are other hunts (`updated-site-shape.md`, `upgrade-runner-hunt.md`).

## How is the old site filled?
- Tag v2026.4.10 in a worktree (`upgrade-test-from-tag.md`), its database utf8mb4 and every client called with `--default-character-set=utf8mb4`, else Turkish letters are lost before the update.
- A PHP script that loads the old `init.php` and calls the old release's own functions for ERP and Workspace; plain rows for the rest, in the shape its screens write. Order status is incomplete, complete, exported or cancelled; type online, local or marketplace; `user` password algorithm 0 is MD5, 2 the current hash, 3 none.
- Both sites get their own local SMTP sink through the `*_SMTP_*` defines in `data/config.php`; jobs run from the command line with `--now`, later days with `faketime`.
- Dump both databases before any test that writes, and put them back after it, `config.php` too: a save of the mail settings writes that file, not the database.

## What was compared, old release against updated site?
- Order, line, tax, stock and opt-in sums; refund plans and refunds by lines on 25 old orders; returns; cancel and restore; five old carts recomputed; ERP lists, recurring drafts and order invoices.
- About 2,800 addresses as visitor, member and each role: status, words, prices; who opens and edits what.
- All jobs at once and at +2, +7, +31 and +62 days: nothing old mailed again. An order shipped and a form sent after the update: each automatic e-mail went out once.
- Every old record and every settings screen saved unchanged; then the steps rerun: only two marker rows added to `config_text` (`consent_from_trail`, `theme_light_selector`).
- PHP log of the updated site: two warnings, both from the demo theme's own `data/layouts/476.php`.

## Which differences are meant?
- An article's views are the sum over all its pages (`designer/comment-record-threads.md`), so a list may jump from 2 to 250.
- A product that is an event's ticket loses its box on an order form and links to the event's dates (`commerce/event-ticket-only-by-date.md`).
- A signed-in member now answers the CAPTCHA, staff do not (`waf/form-submission-checks.md`).
- An order invoice may be one kurus lower (`erp/erp-order-charges-vat.md`). Automatic campaigns except abandoned carts become Workspace flows in the first general job.

## What looked like a fault and was the script?
- Posting only the fields inside `<form>`: E-mail sending's server boxes sit in a sheet outside it, so such a save clears the SMTP server; a browser posts them and keeps it. An all-day event is refused the same way. Try such a find in a browser first.

## What was not compared?
- Real payment, SMS, marketplace and e-document services; the visitor report's totals; a site of a release before 2026.4.10; a large database.

Related: docs/memory/release/upgrade-test-from-tag.md, docs/memory/release/rerun-upgrade-steps.md
