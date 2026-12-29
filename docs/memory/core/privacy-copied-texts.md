---
name: privacy-copied-texts
description: An erasure and the texts the software copied by itself (bank words on a payment, site log, product audit lines, import reports); the card "Where the name may still stand"
module: privacy_copied_texts, privacy_names_left
---

## Which copied texts lose the name?
- Architect (2026-12-25): the erasure replaces the name in the texts the system copied by itself; the bank's own statement line and what a person typed stay, and the result screen names every kind it left with a link to each record. The erasure is not finished until those are looked at.
- `includes/fn/privacy_copied_texts.php`, entries `erp_bank_cash`, `erp_bank_ledger`, `site_log`, `product_audit`, `import_reports` of `pg_privacy_erase_tables()`; computed by `pg_privacy_copied_scope()` before anything is written.

## How is a text tied to the person?
- Never by the name alone: somebody else may have it.
- A payment or collection of their current account whose description is, byte for byte, the bank line of the same till, day and amount. Its words go whole ("Bank statement line"): a bank cuts, turns and transliterates names. The account movement and the `erp.receipt.*` line of the ERP audit trail follow it. A movement typed by hand and matched to a line later stays.
- A site log line: the ERP audit trail's changed line has the same sentence within two seconds, or an audit line of their contact or account was written by the same user within two seconds and the line holds the name.
- An audit line of a product they sold to the store (purchase order or purchase invoice of their account), unless a namesake's account sold it too.
- A line of an import's report: their address stands in it, or its key made their contact. A running import is left and listed.

## Which names are looked for?
- The contacts' names, those their audit lines kept (merged, corrected), the accounts' titles now and before; the name on the bill only when these say nothing. Turkish letters, case and the last name first are matched, whole words only.
- A name of one word is looked for in the person's own records alone; the screen says so.

## What is "Where the name may still stand"?
- `pg_privacy_names_left()` (`includes/fn/privacy_names_left.php`), one list for the erase screen (dry run and result), the Answer tab of a privacy request, and the erasure's audit line (`names_left`: kinds, counts and ids, no name). A new kind is a row of `pg_privacy_names_left_kinds()`.
- On the person's own records one word of the name is enough, elsewhere the whole name counts. At most 2,000 rows a kind are read ("+" after the count) and 100 linked. With the ERP switched off its kinds are counted, not linked.

- Architect (2026-12-25, #20708): guest comments that carry exactly the name (case, Turkish letters and outer spaces aside) are listed with a link each as possibly somebody else's, none ticked or changed. One of the person's account is erased as before.

- Architect (2026-12-25): also listed: a bank statement whose columns are not chosen yet, accountant packs already made (by a document, a payment or a balance of the person's account in the pack's period), PDFs kept with invoices, waybills and letters, and Site Log lines that hold only the address or the user name.
- Site Log lines carry the day the last of them is gone by itself (`goes`; `PG_PRIVACY_SITE_LOG_KEEP`, the 180 days of `log_activity()`), on the screen and in the audit line.

- Also listed (#23156; before, not a word): lines of waybills, repeating expenses, notes of make entries, of other people's bookings and of other contacts.

- The files of imports in use, the import keys, key code notes and letter addresses: `erasure-imports.md`, `erasure-sent-copies.md`.

Related: docs/memory/core/erasure-workspace-names.md, docs/memory/core/privacy-waiting-events.md, docs/memory/core/erased-person-shown.md, docs/memory/core/erased-public-addresses.md, docs/memory/core/personal-data-erasure.md, docs/memory/erp/erp-audit-erased-person.md, docs/memory/erp/erp-bank-statement-lines.md
