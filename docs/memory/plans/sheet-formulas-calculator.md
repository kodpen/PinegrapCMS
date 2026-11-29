---
name: sheet-formulas-calculator
description: Plan (owner 2026-11-29, poll 276): the Excel editor's formulas rise to the calculator's level (IF, ROUND and twelve more, comparisons, ^, %) and become visible (hint line, Functions list); SC1 to SC5
priority: 6
---

## What is asked?
- Owner (2026-11-29, the architect's window): "ayrıca formülleri de kullanmayı düşünebiliriz (excel ayarında olmasada kanaldaki tablo ayarında olur değişkenli kullanım dahil)".
- What was found: a workbook cell already takes five functions and `+ - * /` (`platform/office-sheet-formulas.md`), but nothing on the screen says so; the variables he names are cell addresses there.
- Owner (2026-11-29, agent channel poll 276): "Hesap makinesi düzeyi". Not chosen: "Beş işlev kalsın". Recorded in `workflow/decisions-made-product-126.md`.
- Drawn: `ui/sheet-formula-level-drawing.md`, boards F1 and F2; where a board and the steps' words differ the drawing wins.

## Which rule holds after it?
- A simple formula may also hold the comparisons `= <> < > <= >=`, the power `^`, a percent sign after a value, and IF, IFERROR, AND, OR, NOT, ROUND, ROUNDUP, ROUNDDOWN, ABS, SQRT, POWER, MOD, PRODUCT, MEDIAN.
- With today's SUM, AVERAGE, MIN, MAX, COUNT that list is the limit; a further function is a new owner decision. PMT and INSTALLMENT stay the calculator's: the poll's list did not name them.
- A formula's result is a number. A formula whose result would be a truth value or a text (a comparison at its top, AND, OR or NOT at its top, IF without both answers, a text in quotes) is not simple: it stays locked as every other formula does.
- Architect (2026-11-29): each result equals Excel's, and where Excel and the calculator differ the sheet follows Excel. Why: the file is opened in Excel again and must show the figure the editor showed.
- The file keeps English names (`<f>`); the editor shows and reads the panel language's names, and reads the calculator's unaccented spellings too (`EGER`, `KAREKOK`).
- A formula is visible: a hint in the status line and a "Functions" list in the format bar.

## What must it never do?
- Change `includes/workspace/calc.php` or its results: the calculator, the data table's formula column and the note's calculation stay as they are.
- Change the schema, or what a locked formula keeps and loses (`platform/office-cell-locks.md`).
- Add a function to one of the engine and its JavaScript twin alone: `tests/office_formula_twin_test.php` runs every case through both.
- Move a formula's references on fill down or paste, read another sheet, a name or an array: not built (`platform/office-files-scope.md`).

## Which steps? (tests red first; each waits for the one before it)
- SC1 (M) the hint line and the "Functions" list from one registry, with today's five functions. Opened on a sandbox.
- SC2 (M) after SC1: truth values, comparisons, `^`, percent, IF, IFERROR, AND, OR, NOT in the engine and its twin.
- SC3 (M) after SC2: the nine number functions; the list complete; a test ties the sheet's list to the calculator's.
- SC4 (S) after SC3: a figure typed the site's way inside a formula (`=B2*1,5` on a site whose decimal is a comma).
- SC5 (S) close-out after SC4: the lasting facts to `platform/`; this file and its three steps files deleted.
- Detail: `sheet-formulas-calculator-steps.md` (SC1), `-steps-2.md` (SC2), `-steps-3.md` (SC3 to SC5).

## What is not covered?
- A number format that shows nothing until the save, and never on a text cell: issue #12542, a fault of its own.
- Lookup, text and date functions, other sheets, names, charts, pivot tables, page layout: a spreadsheet program's work (board F1, right).
- The data table's formula column and the calculator: they hold this list already.

Related: docs/memory/ui/sheet-formula-level-drawing.md, docs/memory/platform/office-sheet-formulas.md, docs/memory/platform/office-formula-engine.md
