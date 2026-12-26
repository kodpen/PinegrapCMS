---
name: erp-audit-erased-address-titles
description: Personal data erasure and the ERP audit trail, second part: the e-mail address in the "was e-mailed to" log lines, the account's earlier titles, what the erase screen says was not cleaned
module: privacy
---

## Which log lines carry an e-mail address?
- Ten sentences, in `erp_audit_mail_sentence_keys()`: the reconciliation letter (it is also the account's statement); invoice, quote and purchase order, each from the screen and through the API; receipt and payment from the screen, one line for both through the API (an API send writes both lines). A test compares the list with the code: a new "… was e-mailed to {var:2}" line goes into it.
- Every address of such a line becomes the person token, the value the erasure writes to the account's e-mail and to `erp_document_mails`.
- The letter is found by the account's title, a document by its number. Both must be no other account's; otherwise only the person's own address goes (`erp-audit-erased-own-address.md`).
- "Accountant pack for … sent to …" names the accountant and no account: not touched.

## Which earlier titles are found?
- The trail keeps no title change with its before and after. Changing an account announces no event, and the account screen logs "erp account (new title) was changed": the new title alone, no id, no old title.
- What the account's own rows do carry: the opening title (`erp.account.created`), and "ERP account #5 (title) was changed through the API" (`erp_audit_numbered_account_sentence_keys()`), whose id says whose title it is. These titles and the present one are collected first, then replaced by exact match.
- A title only the account screen gave, between two others, stays in the trail: no row ties it to the account, and guessing could rewrite another person's line.
- A line with the account's id is rewritten even when another account has the same title.

## What does the erase screen say?
- In the card "Where the name may still stand" (`core/privacy-copied-texts.md`), when an ERP account or a line of the trail is among them: notes written by hand and lines that may belong to another account with the same title are not cleaned (`pg_privacy_erase_left_notes()`).
- Architect (2026-12): both are left on purpose; a person looks at them.

## Which ERP files are loaded when this runs?
- `audit.php` alone (`_pg_privacy_erase_erp_audit_load()`). What `erp_audit_erase_*()` calls from another file of the module is loaded where it is called, as `receipt_numbers.php` in `erp_audit_erase_mail_lines()`; without it the action ended in an error and nothing was changed.
- `tests/helpers/erp_audit_erase_alone_run.php` runs them with that one file. The other tests of the trail share a process with every file of the module and do not see a missing load.

## What is left?
- On a document that is gone, or whose number another account's document has too: an address that is not one of the person's own.

Related: docs/memory/erp/erp-audit-erased-person.md, docs/memory/erp/erp-audit-trail.md
