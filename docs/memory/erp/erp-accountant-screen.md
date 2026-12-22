---
name: erp-accountant-screen
description: Accounting › Accountant (erp_accountant.php), the accountant's own screen: period and Build the pack in the head; tabs Summary, Sales, Purchases, Packs, Settings; why its figures are the pack's
---

## Why is there an accountant's screen?
- Owner (2026-12-11, `workflow/decisions-made-product-208.md`): the accountant is invited, reads the period on a screen of their own and takes the files there, with no monthly mail traffic. No schema change: the invitation writes the two rights the user row has.
- The figures and rows come from the pack's own source (`erp_accountant_collect()`, `erp_accountant_documents()`), so the screen and the workbook never differ. The pack, its link, the monthly job, the period lock and the read-only right were kept as they were.

## How is the screen put together?
- Menu and title "Accountant", list width (`pg-measure-list`). Toolbar: the period at the left, the one filled button "Build the pack" at the right; its dialog asks only "With the documents".
- The period: a select of the last eighteen months, last month first, "From - to" its last choice (two dates and Show). The tab and the period stay in the address (`tab`, `month` or `range=dates&from&to`); every action goes back to its tab with the period kept.
- Tabs (`#erp_accountant_tabs`, `pg-seg pg-list-seg` links: one row that scrolls in itself on a phone, a script bringing the open tab into it): Summary, Sales, Purchases, Packs, Settings. Settings only for whoever may change ERP settings and is not read-only; the read-only accountant sees the other four, with no Send link button.
- A plain `pg-seg` there widened the page past 390 px (#17670).

## What does Summary show?
- `erp_accountant_screen_summary()` (`includes/erp/accountant.php`, pure, `tests/erp_accountant_screen_test.php`): a card a kind the pack's Summary sheet has (sales, sales returns, purchases, returns to suppliers, expenses when there), its count, Taxable Amount, VAT, a second tax when any card has one, Total.
- Under them a VAT card: calculated, withheld VAT on sales when the rule takes it off, deductible (expense VAT included), the difference, a quiet "VAT report" link on the same period. One help line: base currency, cancelled left out and how many. Nothing at all: "No document in this period."
- `collect` runs with `cash => $can_cash`, the pack's till-sheet rule.

## What do Sales and Purchases show?
- One side's documents on the list table driver, printed whole (`erp_accountant_sales`, `erp_accountant_purchases`), rows by `erp_accountant_screen_documents()` (pure, `tests/erp_accountant_documents_tab_test.php`): the pack's rows, never drafts.
- Columns: date, number, account (kept title, else the live card), taxable amount, VAT, a second tax when a row has one, total, a state pill; the document's currency, a foreign total with its base figure under it. A return has a "Return" pill and "Of <number>"; a cancelled one is grey, outside the totals. Oldest first.
- The number opens the document (`edit_erp_invoice.php`), for the accountant too. No bulk action. Under the list a Totals card in the base currency. #15074.

## What are Packs and Settings?
- Packs: the pack table with Download and Send link (`erp-accountant-pack.md`). A pack with till sheets shows "Needs the right to see the tills." to a user without that right, except the monthly pack for the "Monthly, by itself" address (Architect (2026-12-13), #15290).
- Settings: folded rows (`pg_settings_fold()`): "The accountant" (`erp-accountant-access-row.md`), "Monthly, by itself" (pill On/Off), "Period lock" (pill Locked/Open). A refused field opens its row.

## Who lands here?
- An invited accountant, after the sign-in and from the invitation's and the monthly pack's e-mails (`erp-accountant-access-row.md`).

Related: docs/memory/erp/erp-accountant-pack.md, docs/memory/erp/erp-accountant-access-row.md, docs/memory/workflow/decisions-made-product-208.md, docs/memory/ui/screen-composition-rules.md
