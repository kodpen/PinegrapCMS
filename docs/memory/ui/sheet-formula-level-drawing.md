---
name: sheet-formula-level-drawing
description: The drawing of formulas in the Excel editor at the calculator's level (2026-11-29, poll 276): board F1 the list and its limit, F2 the hint line and the "Functions" list; labels in English
---

## Where is it?
- `docs/memory/ui/sheet-formula-level-drawing/level.html` (removed once built; in git at `592ad1f18a`) with `level-dark.jpg` and `level-light.jpg`. Its labels are Turkish as the owner reads them; this file names them in English as the code does.
- It is the composition of the sheet formulas at the calculator's level, built in #12564, #12584, #12634, #12664 (`platform/office-sheet-formulas.md`). An earlier state of the sheet, the two levels side by side, was the picture of agent channel poll 276 (message 16051); the sheet here shows the answered level only.
- Every part on it is one the Excel editor or the panel has: the format bar's buttons, the status line, a menu with group headings. A step builds it from the editor's classes, not from the sheet's.

## Board F1: the list and its limit
- Left, the card "Calculator level" with the pill "Decision": the same list as the data table's formula column and the calculation in a note; the result is a number.
- Functions as chips, in the names a Turkish panel types. Today's five: SUM, AVERAGE, MIN, MAX, COUNT (TOPLA, ORTALAMA, MİN, MAK, SAY). New, in blue: IF, IFERROR, AND, OR, NOT (EĞER, EĞERHATA, VE, YADA, DEĞİL), ROUND, ROUNDUP, ROUNDDOWN (YUVARLA, YUKARIYUVARLA, AŞAĞIYUVARLA), ABS, SQRT, POWER, MOD (MUTLAK, KAREKÖK, KUVVET, MOD), PRODUCT, MEDIAN (ÇARPIM, ORTANCA).
- Operations: today's `+ - * /` and brackets; new: the comparisons `> < = <>` (with `>=` and `<=`), the power `^`, a percent sign after a value.
- Three examples with what each does: `=IF(B2>100; B2-10; B2)`, `=ROUND(B2/3; 2)`, `=IFERROR(B2/C2; 0)`.
- The foot: "This list is the limit. Each function's result must come out the same as Excel's; the product carries that weight."
- Right, the card "Not built", a spreadsheet program's work: VLOOKUP, INDEX, TEXT, TODAY, another sheet's reference (`Sheet2!A1`), names; charts, pivot tables, page layout. Its foot: a formula of that kind in a file stays locked and is kept as it is.

## Board F2: a formula becomes visible
- The sheet of the file window with its format bar (General, Number, Currency, Percent, Date). New, at the bar's end: the button "Functions" with the ƒx mark.
- The status line under the grid, where it is empty today, holds the hint: "For a formula start with =: =SUM(B2:B9), =B2*C2. Cells are read by their addresses." The names in it are the panel language's. A refusal or a message takes the line as today; the hint returns when the line is empty.
- The opened list of "Functions" in three groups: "Adding and counting" (SUM, AVERAGE, MIN and MAX, COUNT, PRODUCT, MEDIAN), "Condition" (IF, IFERROR, AND with OR and NOT), "Rounding and arithmetic" (ROUND, ROUNDUP with ROUNDDOWN, ABS, SQRT with POWER, MOD). A row: the name in the panel's language and one line of what it does, the first of a group with an example.
- A press on a row writes the function into the cell, the caret after its bracket.

## What does the sheet fix, and what is the step's own?
- Fixed: the list of F1 and its three groups, the hint's words, the place of the button and of the hint.
- The step's own, by the editor's existing menus: the list's width, its scroll in a short window, the button on a narrow bar and on a phone.

Related: docs/memory/platform/office-sheet-formulas.md, docs/memory/platform/office-formula-functions.md
