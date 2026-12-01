---
name: office-formula-numbers
description: Number functions of the formula engine and twin: ROUND family on Excel's 15 shown digits, ABS, SQRT, POWER, MOD, PRODUCT, MEDIAN, Turkish names, the calculator tie test
module: office_formula
---

## Which functions, with which names?
- The registry (`pg_office_formula_functions()`) holds nineteen: "Adding and counting" SUM, AVERAGE, MIN, MAX, COUNT, PRODUCT, MEDIAN; "Condition" IF, IFERROR, AND, OR, NOT; "Rounding and arithmetic" ROUND, ROUNDUP, ROUNDDOWN, ABS, SQRT, POWER, MOD. The list of board F2 is complete (SC3, #12634).
- Turkish as Excel's Turkish spells them: TOPLA, ORTALAMA, MİN, MAK, SAY, ÇARPIM, ORTANCA, EĞER, EĞERHATA, VE, YADA, DEĞİL, YUVARLA, YUKARIYUVARLA, AŞAĞIYUVARLA, MUTLAK, KAREKÖK, KUVVET, MOD. Names fold `ı`/`İ` to `I` and `ğ ş ç ö ü` to `G S C O U`, so the calculator's `KAREKOK`, `ASAGIYUVARLA`, `CARPIM` are read too.

## How are the arguments read?
- ROUND, ROUNDUP, ROUNDDOWN, POWER, MOD take two arguments, ABS and SQRT one; each is one value worked out as arithmetic converts it (empty 0, TRUE 1, a number text its number, other text `#VALUE!`); a range there is not simple. The first error met is the value.
- PRODUCT and MEDIAN read a cell or range as SUM does: its numbers only. With no number PRODUCT is 0 and MEDIAN `#NUM!`; MEDIAN of an even count is the mean of the two middle numbers.

## How does rounding work?
- ROUND half away from zero, ROUNDUP away from zero, ROUNDDOWN toward zero; negative digits round left of the point (`ROUND(1250;-2)` 1300); a fraction of a digit is cut off (`ROUND(2.675;2.9)` uses 2).
- Excel rounds the 15 significant digits it shows, not the double: `ROUND(2.675;2)` 2.68, `ROUND(1.005;2)` 1.01, `ROUNDUP(0.1*3;1)` 0.3, `ROUNDDOWN(0.7*3;1)` 2.1.
- Engine and twin never call `round()` or `Math.round()`: `pg_office_formula_shown_digits()` / `shownDigits()` read the 25-digit text (`sprintf('%.24E')`, `toExponential(24)`) and round it to 15 digits half away from zero; the rounding is then done on that decimal text and read back as a double. PHP's `sprintf()` rounds a tie to even, JavaScript away from zero: neither rounds to 15 digits itself.

## What do the others give?
- ABS the number without its sign; SQRT of a negative `#NUM!`; POWER the value of `^` (`0^0` `#NUM!`, 0 to a negative power `#DIV/0!`, no real root `#NUM!`).
- MOD takes the divisor's sign (`MOD(-7;3)` 2, `MOD(7;-3)` -2); a divisor of 0 `#DIV/0!`. Worked out by `fmod()` / `%`, exact on both sides, then the divisor added when the signs differ.
- Not checked against Excel or LibreOffice (no `soffice` on the machine that built SC3): Excel's MOD limit for a very large quotient, ROUND past 15 digits giving the 15-digit value, a result beyond a double after ROUNDUP.

## How is the list tied to the calculator?
- `tests/office_formula_calculator_test.php`: every function of the sheet is one of `ws_calc_functions()` (`includes/workspace/calc.php`), and every function of the calculator is on the sheet or named in the test with its reason. PMT and INSTALLMENT are named: the owner's list of poll 276 did not hold them.
- A function added to the calculator fails that test until it is sorted: a question for the architect, then an owner decision (`office-sheet-formulas.md`).

## What checks it?
- `tests/office_formula_test.php` (the number sheet: both signs, zero, negative digits, the trap figures, each error code, ranges with text and empty cells), run through PHP and the twin by `tests/office_formula_twin_test.php`.

Related: docs/memory/platform/office-formula-engine.md, docs/memory/platform/office-formula-conditions.md, docs/memory/platform/office-sheet-formulas.md
