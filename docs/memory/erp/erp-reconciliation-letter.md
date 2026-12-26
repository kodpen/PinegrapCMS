---
name: erp-reconciliation-letter
description: ERP account reconciliation letter (cari mutabakat): as-of balance from the ledger, option sanitizing, reference, row cap, e-mail attachments, screen pattern.
---

## How is the letter built? (phase 5)
Files: `includes/erp/reconciliation.php`, `includes/erp/templates/reconciliation_default.html`, `erp_reconciliation.php?id=<account>`, `get_erp_reconciliation_pdf.php`; entry from the `edit_erp_account.php` toolbar.
- As-of, from the ledger: `erp_reconciliation_balance($id, $as_of)` sums `erp_account_transactions` with `doc_date <= as_of`; the `erp_accounts.balance` cache is NOT used. Movements via `erp_account_statement($id, $from, $as_of)`.
- While a deposit to be given back is held, the letter asks for the debt and each deposit by itself: `erp-reconciliation-two-sums.md`.
- Sign is the ledger's: positive = debit (account owes you), negative = credit; the letter sentence is built from it.
- The own-currency sentence and the balance box figure name their own side when they run against the base balance (erp-account-fc-position-side.md).
- It is a movement list, not an invoice list: `paid_total` is today's value and cannot be rebuilt as of a date; the statement is cut exactly by date.
- A cancelled receipt or payment and a cheque's step are named by their document (`erp-movement-words-for-outsiders.md`).

## How are options and the reference handled?
- `erp_reconciliation_options()` falls back to defaults on bad input (today / start of the fiscal year / 7 days) and never errors; `as_of` cannot be after today, `from` cannot be after `as_of`.
- Reference `MUT-{Ymd}-{account id}` is derived, spends no series.
- The reply deadline (`erp_reconciliation_reply_by()`) is Days to reply counted from the letter's date (today, or the balance date if later). It counted from the balance date and moved to today only once that deadline had passed, so a letter written days after its balance date asked for a reply "within 7 days" by a closer date (bug hunt, ERP reconciliation letter).
- 400+ rows (`ERP_RECONCILIATION_MAX_ROWS`) fold into the opening line, deposits into a line of their own; the closing balance is unchanged.

## How is the letter e-mailed?
- `email()` (`includes/fn/mail.php`) takes attachments: `'attachments' => [['name' => …, 'content' => <bytes>, 'type' => …], …]` via `addStringAttachment`; without the option behaviour is as before. The letter PDF goes this way.
- Sending calls `log_activity` and keeps the letter that went (4.65, `erp_archive_reconciliation()`): a row in `erp_reconciliation_log` (reference, dates, reply days, balance, recipient) and the PDF (erp-document-archive.md). Nothing is stamped on the account (reconciliation ends with the other side's reply).

## What is the screen pattern?
- Options are GET (preview iframe `&html=1` with the same options, at least 182mm wide in an `overflow-x-auto` card body so a phone scrolls it as it prints); sending is POST + token + `data-confirm-content`; PDF/İndir are plain links.
- Date fields are `<input type="date">` (Y-m-d) like `erp_aging.php`; the PDF endpoint also accepts the site format (`validate_date` + `prepare_form_data_for_input`).

## How is the screen laid out?
- Work column (`lg:col-8 2xl:col-9`): the Letter options card, its three fields side by side from `md`, then the Preview iframe. Sticky status column after it: the Balance card (as-of balance, side, foreign-currency line, movement count, late fee panel in its footer), then Send by e-mail. No save bar: nothing is saved and sending needs its recipient field (#6919). Before, the balance ran as a full-width strip above a narrow options column and the preview. Pinned by `tests/erp_reconciliation_layout_test.php`.
