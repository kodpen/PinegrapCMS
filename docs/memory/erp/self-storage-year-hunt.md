---
name: self-storage-year-hunt
description: Bug hunt of a self-storage firm's year (2026-12-25): 180 units let by the month, card and transfer, a move, a January rise, late payers, leavers, a firm, an heir; fixed, read clean, left
---

## Which story was walked?
- A firm that rents 180 storage units in five sizes in two buildings: a visitor asks for a unit, gets a quote, signs, pays a deposit and the first month; the rent is billed every month from the day the tenant moved in, by card or by bank transfer, until the tenant leaves.

## What was fixed? (PR #20531)
- ERP dashboard, "Top overdue accounts": an account past due that holds unmatched money is shown with it ("Unallocated: £553.80"), as Aging does; before, a tenant who had sent the money looked like one who had not. The API's dashboard report answered `unallocated` as 0 always; it now has the figure (`erp_aging_summary_fold()`).
- "What is ahead" of the cash flow screen counted a receipt not yet matched to an invoice twice, in the till and as an invoice still to be paid: erp-cash-forecast.md.
- Profit report, By account: a row kept the name on the documents, so after an heir took the lease over the dead tenant's name stood on the year. It takes the account card's title: erp-profit-report-rows.md.

## What read clean?
- Repeating invoices from the 31st through every short month and back to the 31st, quarterly for a firm with three units on one invoice, in EUR for a tenant abroad with no tax number.
- A move in mid-month by a return and a new repeat; a leaver with half a month returned, cleaning taken off and the rest of the deposit paid out.
- Late fee less the held money, reminders and their mail, the reconciliation letter in two currencies, the tenant's own figures on My Invoices.
- Aging, invoices, accounts, repeats, tills, cash flow (its note on foreign tills is right: only their opening column is left out), the tax report of the year against the ledger.
- Issued invoices keep the old tenant's name after the heir takes over; new ones take the new.

## What was left, and why?
- A price rise is a new repeat and the old one stopped; no letter goes out thirty days before. A repeat cannot name its month. Both are known.
- A deposit posted on the tenant's account counts as held money and lowers the forecast unless its receipt is marked "Deposit, to be given back" (`erp-held-deposit.md`); an older one is marked on its own screen.
- Read from earlier hunts and not walked again: the site side (units list, request form, signing a quote, a failing card), the access code, the counter sale of boxes.

Related: docs/memory/erp/erp-money-on-account.md, docs/memory/erp/service-contract-year-hunt.md, docs/memory/platform/landlord-rents-flats-hunt.md, docs/memory/workflow/bug-hunt.md
