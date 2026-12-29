---
name: energy-cooperative-hunt
description: Bug hunt of a village energy cooperative (#23171): members and shares, the money in the ERP, the payout, a member who leaves; what was read clean, what was not tried
---

## What was walked?
- A made-up cooperative of 240 members on a sandbox, a solar roof whose power is sold, one bookkeeper. Shares and the roof's loan were booked as held deposits: they are no sales and are given back.

## What was fixed?
- The printed Statement of an account with a held deposit counted its heading rows as movements and named no first day (`erp/erp-statement-on-paper.md`).
- The accountant pack counted shares and loan as plain Payables, against the ERP Dashboard; #23154 mended it (`erp/erp-held-deposit-beside-balance.md`).
- "Erase personal data" did not say that names typed into a Data table stay (`core/erasure-workspace-stays.md`).

## What was read clean?
- Joining: registration by member number, confirm link and password, a couple with one address, a member without e-mail who waits for staff.
- The register: 240 contacts and 240 Data table rows imported, formulas for gross, tax held back and net, votes by shares; the sums of the rounded rows equal the CSV's.
- The money: a bank statement of 241 lines, 240 share receipts and a loan, power invoices, two instalments, the yearly result; the till, Dashboard, Aging, Balance card, letter and receipts agree.
- The payout: a statement with two payments sent back by the bank is suggested by name and puts the two accounts back; the paid ones show the sum unallocated.
- Leaving: the export and the erasure ask which of the two people of a shared address; the dry run says "Give it back first" of the share; after giving back and erasing, no table but the typed register held the name or IBAN, and the partner stayed.

## What is left as it is?
- "Deposits held before this period" on a statement is the running balance, less than the deposit when the member owes something (`erp/erp-statement-papers-held-deposit.md`).
- No feature, so no fault: a payment file for the bank, a payout to many accounts at once, a letter for each member in one run, a share moved to another account (give back and receive again), a vote module, a member number given by itself.

## What was not tried?
- The invitation by e-mail and post, the reminder to those who did not open it, the vote and the minutes: `designer/general-assembly-hunt.md` and #23165 have them.
- The board's channel, the bookkeeper as a guest, a board member who steps down; an application refused and paid back by card; heirs of a member who died.

Related: docs/memory/designer/general-assembly-hunt.md, docs/memory/erp/erp-held-deposit.md
