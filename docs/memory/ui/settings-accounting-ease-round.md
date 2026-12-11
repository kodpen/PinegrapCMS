---
name: settings-accounting-ease-round
description: Ease round ER8 of Site Settings › Accounting: one line of help a field, the rest in each row's "How does this work?" drawer, Web orders' line and pill, the page filter that showed hidden cards
module: accounting_settings_fold
---

## What stopped the job (set a shop up to issue invoices by itself)?
- Used on a sandbox at 1440 and 390 px, light and dark (#15033). Twenty-two help texts ran over one line (up to 382 characters); the field to change was lost among them.
- Nothing on the closed Web orders row said whether invoices were issued on their own or with which filters; no row named the steps of the job.
- Fault met: outside Turkey the E-Invoice and e-Fatura threshold cards, drawn `d-none` after the rows, stood open under the rows in their old look. The page's "Search this page" filter cleared every card's `d-none` on its first pass.

## How is the pane laid out now?
- Each field keeps one line of help, at most 130 characters (English). The whole old text stands in its row's drawer under the field's label: `pg_accounting_help($guide, $row, $label, $line, $more)` keeps it and returns the line.
- Rows with a drawer: Documents, Sales, Web orders, Customer accounts, Foreign currency, Reminders and notices, E-Invoice. A ghost button "How does this work?" heads the row's card (`pg_accounting_guide_button()`); the drawer is `pg-acc-guide-<row>` (not `pgset-`), printed into `$pg_settings_modals`, titled "How does this work?" with the row's name under it.
- Web orders' drawer opens with five numbered steps "To issue invoices on their own" (`pg_accounting_auto_invoice_steps()`): switch the ERP on, an invoice series, pick the moment, narrow it, watch the bell.
- Web orders' line names what is on while invoices are issued on their own: "Invoiced once paid · orders from 100 $ · buyers with a tax number · marketplace orders too · e-mailed to the customer"; pill On, or Off while issued from the order screen (`pg_accounting_fold_orders(…, $filters)`).
- Enable the ERP module's help is one line.
- The page filter (`backend.src.js`, the `#pg_settings_sections > div` cards) leaves out a card drawn hidden, so it stays hidden on every settings screen.
- Nothing posted changed: `tests/settings_accounting_ease_test.php` pins the 41 field names; the save is untouched.

## What was left for a second round?
- The ERP module's own cards (`includes/erp/settings_cards.php`, also drawn on ERP Settings): Late payment fee's intro (236 characters), e-Fatura threshold's (347), Stock planning's (150), Accounting rules' expense line; the e-document providers' lines from `prep.php` (Paraşüt 146, İşbaşı 171). They need a drawer on ERP Settings too.
- The Paraşüt label "Enable Parasut Configuration" and "Select field to used as Republic of Turkey identification number" read poorly; renaming them is the architect's call (shared keys).

Related: docs/memory/ui/settings-accounting.md, docs/memory/ui/settings-accounting-open-rows.md, docs/memory/ui/panel-ease-round-rules.md
