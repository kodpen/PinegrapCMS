---
name: erp-audit-erased-own-address
description: Personal data erasure and the ERP audit trail: the person's own e-mail address leaves every "was e-mailed to" line; which addresses are known, when a shared one stays and is counted
module: privacy
---

## Which lines lose the person's address?
- Architect (2026-12-22): in the seven sending sentences the address goes when it equals one of the person's, case and outer spaces ignored. The title or document number may be anybody's and stays, with the rest of the line.
- Symptom: a letter sent under a title only the account screen gave, or under a title two accounts have, kept the erased person's address.
- It works without a current account too: a customer whose address stands in a company's invoice line.
- On the person's own letters and documents every address goes, as before (`erp-audit-erased-address-titles.md`).

## Which addresses are known?
- `_pg_privacy_erase_known_emails()`: those the person was found by, both addresses of their current accounts, and those on their orders and invoices.
- An address changed before the erasure that none of these holds cannot be found; the erase screen says so.

## When does it stay?
- When a current account, contact or user that is not the person's has the same address (`_pg_privacy_erase_shared_emails()`), and the line is not the person's own: another title or number, or one another account has too. A company account that has the person's address counts. On the person's own letters and documents a shared address goes with the rest, as in `erp_document_mails`.
- The erase screen gives the number of such lines (`erp_audit_left` of `pg_privacy_erase()`), the same in the dry run.

## Where is it read?
- In `pg_privacy_erase()`, not in `pg_privacy_erase_scope()`: the export and the retention rules build the scope for each person, and this reads the whole trail.
- A replaced address is a 64-character token without "@". The sentence is still recognised with one in it, so the second recipient of an e-mail can be erased later.

Related: docs/memory/erp/erp-audit-erased-person.md, docs/memory/erp/erp-audit-erased-address-titles.md, docs/memory/core/personal-data-erasure.md
