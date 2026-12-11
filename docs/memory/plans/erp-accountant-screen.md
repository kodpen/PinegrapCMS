---
name: erp-accountant-screen
description: Plan (owner 2026-12-11): Accounting › Accountant becomes the accountant's own screen, with the period's figures and documents on it, the packs, an invitation and an access row; steps AC1-AC5
priority: 5
---

## What is asked?
- Owner (2026-12-11, `workflow/decisions-made-product-208.md`): "özellikle mali müşavir ekranı mantıklı geldi bana". The accountant is invited, reads the period on a screen of their own and takes the files there, with no monthly mail traffic.

## What is there already?
- `erp_accountant.php` (menu "Accountant pack"): four cards one under another, Accountant (the monthly sending), Period lock, Build a pack, Packs. Nothing of a period is read on the screen: a pack is built first (`erp/erp-accountant-pack.md`).
- The read-only right `user.manage_erp_readonly` (`erp/erp-readonly-accountant-right.md`), given on Edit User. An account's set password link e-mail (`core/admin-new-account-email-link.md`).

## How is the screen put together?
- `erp_accountant.php`, menu and title "Accountant", a list screen's width. Parts from the Design examples screen, by `ui/screen-composition-rules.md`.
- Head: the title; the period (a month, last month first; "From - to" as the control's second choice); at the right the one filled button "Build the pack" for the period shown, "With the documents" asked in its small dialog.
- Tabs (the segmented control): Summary, Sales, Purchases, Packs, Settings. The period stays across the tabs and in the address.
- Summary: one figure card per kind the pack's Summary sheet has (sales, sales returns, purchases, purchase returns, expenses): the number of documents, then Taxable Amount, VAT and Total as value rows. Under them a result line: calculated VAT, deductible VAT, the difference, and a quiet link "VAT report". One line of help: base currency, cancelled documents left out. An empty period: "No document in this period."
- Sales, Purchases: the period's documents on the list table driver (`ui/list-table-erp-lists.md`): date, number, account, taxable amount, VAT, total, a state pill; returns in the same list, marked; a cancelled one marked and outside the totals. A row opens its document. No bulk action.
- Packs: today's table and its actions (Download, Send link, Make a link), unchanged.
- Settings, only for whoever may change ERP settings: folded rows, one open at a time. "The accountant", "Monthly, by itself", "Period lock".
- "The accountant" lists every user with the read-only right. State: nobody yet, grey "Not invited"; a set password link not yet used, amber "Invited"; else teal "Has access". Opened: name and e-mail with the filled "Send the invitation"; for a listed person "Send the invitation again" and `pg-button-danger` "Remove access", its confirm saying the person stays a user and no longer reads the accounting.
- A read-only accountant sees Summary, Sales, Purchases and Packs: no Settings tab, no link or send button (today's rule).

## What does not change?
- The pack's content, its link, the monthly job, the period lock's rules, what the read-only right refuses. No schema change.

## Where are the steps?
- `erp-accountant-screen-steps.md`.

Related: docs/memory/workflow/decisions-made-product-208.md, docs/memory/erp/erp-accountant-pack.md, docs/memory/erp/erp-readonly-accountant-right.md, docs/memory/ui/screen-composition-rules.md
