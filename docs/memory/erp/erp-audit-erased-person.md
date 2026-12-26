---
name: erp-audit-erased-person
description: What a personal data erasure changes in the ERP audit trail (erp_audit_log): the name goes, the row stays; which events carry a name, how log lines are found, what is left (#17734)
module: privacy
---

## What does an erasure change in the ERP audit trail?
- Symptom (#17734): the erased person's name stayed readable and searchable in ERP > Audit trail and its CSV. The account and its invoices lost it, the trail did not.
- Architect (2026-12): the name goes, the row stays, as `workflow/decisions-made-product.md` ("What does a personal data erasure keep?") says for `audit_log`.
- Scope: the person's `is_person` current accounts (`account_ids` of `pg_privacy_erase_scope()`) and their documents. `label` of an account line becomes the account's new title; payload keys take the values the erasure writes to the account (`pg_privacy_erase_erp_audit_fields()`).
- Never changed: number of rows, id, time, `request_id`, source, user, IP, event, record, amount, other payload keys.
- The erasure writes one line an account, `erp.account.erased` ("Personal data erased"), with no name. It is written straight to the trail, not announced: no webhook or flow hears it.

## Which events carry a name?
- Two of them: `erp.account.created` (label, `title`, `tax_number`) and `erp.quote.signed` (`signer_name`). Invoice, receipt, delivery note and purchase order payloads hold ids, numbers and amounts. A quote's `state` is its stage, not a province.
- A new payload key that names the buyer needs its row in `pg_privacy_erase_erp_audit_fields()`.

## How are the free text lines (event `log`) found?
- They hold no record id. In a request that also announced an event of the account or its documents, every "(title)" is replaced, and the signer's name in a signature line.
- In any other request ("erp account (…) was changed") only the sentences of `erp_audit_account_sentence_keys()` count, in any shipped language, with the title in the account's place. A test compares that list with the code: a new log line naming an account goes into it.
- Titles searched: the account's title now and every one its own rows carry (`erp-audit-erased-address-titles.md`).
- Another account with the same title: a line that could be its own stays.

## Where does it run?
- Entry `erp_audit_log` of `pg_privacy_erase_tables()`, before `erp_accounts`: the old title finds the lines. The summary counts the lines that change. `erp_audit_erase_write()` holds the only UPDATE of the table.
- No retention rule reaches it (`pg_privacy_rules_never_entries()`), as none reaches the accounts.

## What is left?
- Text a person typed: a receipt's `description` (words copied from a bank line go, `core/privacy-copied-texts.md`), an invoice's `notes`; a title only the account screen gave between opening and now; the typed name in "opened under the name GİB registers … instead of …".
- An e-mail address that another current account, contact or user has too: lines that are not the person's own keep it, the erase screen counts them.
- An old address the person changed before the erasure and that no record holds any more: it cannot be found, the erase screen says so.
- Incoming e-invoices and expenses name a supplier and no current account.

Related: docs/memory/erp/erp-audit-trail.md, docs/memory/erp/erp-audit-erased-address-titles.md, docs/memory/core/personal-data-erasure.md
