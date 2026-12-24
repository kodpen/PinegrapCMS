---
name: erp-waybill-customer-kept
description: Whose name, tax details and address a delivery note (waybill) shows after the ERP account is changed: its own copy in erp_waybills.account_*; when it is taken, older notes, the reads that show it
---

## Which customer does a delivery note show after the account's card changes?
- The one it was written for: name, tax number, tax office and address as the account read when the note was saved, in the nine `erp_waybills.account_*` columns. Before, a note drawn again (a cancelled one, one with no kept PDF, `?html=1`) took them from today's account, while the invoice kept its own.
- Owner (2026-12-23): the note keeps its own copy, as the invoice does (`docs/memory/workflow/decisions-made-schema-89.md`).

## When is the copy taken, and by which code?
- In the note's own INSERT, by `erp_waybill_account_copy_sql($account_id)`: the invoice's rule (`erp_invoice_snapshot_account()`), the account card at the moment the document is issued. A note has no draft, so that is the moment it is saved.
- Every way to a note goes through `erp_waybill_create()`: New Delivery Note, a note for each address, the order's card, an invoice's note, the Site API. A new way calls it too.
- A note written for an invoice copies the account, not the invoice's copy.
- Code that runs before the site's upgrade has the columns leaves them out (`account_postcode`, the last one added, is asked for).

## What does an older note show?
- Its copy is empty (`account_title` is ''), so it reads the account as it is today, whole. Nothing was filled in backwards, and the two are never mixed: a copy without a state prints no state, though the card has one now.

## Which reads show the copy?
- The PDF (`erp_waybill_account()`), and the account's name on the note's screen, the drawer, the Delivery Notes list, the files screen and the API's `account_title` (`erp_waybill_account_title()`).
- The files screen's search finds a note by the kept name and by today's.
- A read of `w.*` names the account's title `live_account_title`. `a.title AS account_title` after the star hides the copy, as PHP keeps the last column of a name.
- `erp_waybills_for_invoice()` keeps the live name: its refusal tells the operator which account to choose in today's list.
- No driver sends an e-Delivery Note yet. `send_waybill` is handed the whole row, copy included; `erp_edoc_invoice_party($waybill)` reads it by the same rule.

## What does erasing a person's data do to it?
- The note's copy follows the invoice's rules (`pg_privacy_erase_tables()`).

Tests: `tests/erp_waybill_customer_kept_test.php`. Related: docs/memory/erp/erp-waybill-issued-by.md, docs/memory/erp/erp-internal-waybill.md
