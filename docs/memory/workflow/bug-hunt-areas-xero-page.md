---
name: bug-hunt-areas-xero-page
description: Bug hunt of Xero's Connections page (2026-12-06): the Status organisation line, Connection details and its three forms; the three faults fixed, what read clean
module: xero_page
---

## What was read?
- `includes/fn/xero_page.php` (the Status card's organisation line, Connection details: application, organisation, Ledger accounts, Tax rates, and the three saves) and the Xero part of `connections.php` (the save action, Disconnect, the return from Xero's sign-in), with `includes/fn/xero.php` and `tests/xero_test.php`.
- The accounting sync and its Events card were left out: hunted before (`bug-hunt-areas-accounting-sync.md`).

## What was fixed?
- A page of Connection details opened before another organisation was chosen saved its tax rate matches against the new one: Xero's tax types (OUTPUT2, TAX001) are the same words in every organisation, so they passed the reread. The Ledger accounts and Tax rates forms now carry the organisation (`xero_tenant_form`) and the save refuses another (`pg_xero_page_form_tenant_matches()`).
- With Xero connected to several organisations and none chosen, QuickBooks could connect; choosing an organisation on Xero's page then moved the books to Xero with QuickBooks still connected (`pg_accounting_sync_target()` prefers Xero). The organisation part now says to disconnect QuickBooks first and the save refuses (`pg_xero_page_books_elsewhere()`).
- The help line under Tax rates said only the EU standard rates are listed; each EU state's reduced rate is listed too since #12363.

## What was left?
- QuickBooks' Tax codes help line (`quickbooks_page.php`) said "the EU standard rates": outside this hunt's file, opened as issue #14103; it now uses Xero's key, pinned by `tests/quickbooks_page_tax_codes_test.php`.

## What read clean?
- The Accounting gate on the page and on every save; CSRF token on the forms; Xero's words escaped; accounts reread and refused off their role; tax types reread and refused when not offered; another organisation empties the accounts; Disconnect forgets the state; a kept account or tax rate no longer offered shown with a note.

## What was not tried?
- No call to a real Xero organisation (no test keys) and no database run: unit tests of the pure parts only (`tests/xero_page_test.php`).
