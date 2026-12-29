---
name: erp-statement-on-paper
description: Ctrl+P on ERP Edit Account prints the Statement alone, and on Edit Till the Cash Book alone: the printed head, the print rule block, what it hides, how another edit screen takes it
---

## What does Ctrl+P print on Edit Account and Edit Till?
- The movements alone, under a head the screen does not show: the shop's name and when the page was made, "Statement" or "Cash Book", the account's or till's name, tax number and tax office (type, bank and IBAN for a till), the balance with its side, and how many movements lie between which two days.
- The form, notices, menus, buttons and an open tour are not printed. Before, the form took the first two and a half sheets and 320 movements came to 33 A4 sheets; they are 15 or fewer now (issue #18156).
- The sheet keeps the order of rows chosen on the screen (the column headings sort). The Statement printed with Ctrl+P has no period choice: the days printed are those of its first and last movement; the heading rows of an account with a held deposit are neither counted nor dated (before, "246 movements" for 241, with no first day, #23171). The Cash Book has one (`erp-till-period.md`): its sheet names the days asked for and the balance at their end.
- A cancelled movement and a cheque's step are named by their document on the sheet (`erp-movement-words-for-outsiders.md`).

## Is there another printed statement?
- The Reconciliation Letter (`erp-reconciliation-letter.md`) also lists movements, for a chosen period, but it is a letter that asks for an answer.
- The Statement card's PDF button (`erp-statement-pdf.md`) gives the plain statement for a chosen period, in the account's language, to hand over. Ctrl+P prints the screen, in the panel's language.

## Where is it built?
- `includes/erp/statement_print.php`: `erp_statement_print_head()` and `erp_statement_print_period()`. The head carries `d-none`, so the screen never shows it.
- The rules are the block "An ERP statement on paper" of `assets/css/backend.src.css`, bound to the body class `erp-paper-screen` and the row `.erp-paper`; everything else beside that row is hidden.
- Another edit screen with a list under its form takes it by the body class, the row class and a head of its own.

## Which traps does the block deal with?
- Colours are written out, not read from the tokens: a dark panel would print pale text on white.
- `@page erp-paper` says only `size: portrait`: the paper stays the printer's (A4 or Letter). It is a named page set on `body`, because a plain `@page` in the bundle would turn every screen's paper.
- `tfoot` repeats on every sheet and would read as that sheet's total: `table-row-group`, with the last movement kept beside it.
- A tour or a dialog is a child of `body` and fixed, so it was drawn over every sheet: every child of `body` but `.software-container` is hidden.

## How is it checked?
- `tests/erp_statement_print_test.php` pins the head, the marks on both screens and the rules. The sheets were looked at from Chromium's `page.pdf()`; the sandbox serves the built bundle, so build it, print, then `git checkout` it.

Related: docs/memory/erp/erp-reconciliation-letter.md, docs/memory/ui/print-views-light-paper.md
