---
name: workspace-calc-numbers
description: Figures inside a workspace sum (ws_calc_tokens(), ws_calc_inline(), #3398): read the site's way, leading %, English comma separates arguments, "=" line errors
---

## How is a figure inside an expression read?
- `ws_calc_tokens()` reads it with `ws_calc_figure_at()`, by the site's separators (`ws_calc_decimal_comma()`), as `ws_calc_number()` reads a lone figure.

## Which sites read a decimal comma?
- Every one whose panel writes figures with a decimal comma: `ws_calc_decimal_comma()` asks `pg_number_separators()` (`ws_calc_separators_comma()`), so German (1.234,5) reads `1,5` as one and a half, as Turkish does. Below, "Turkish" stands for every such site.
- Only a Turkish site (`ws_calc_turkish()`) writes a share `%20` and puts TOPLA, EĞER… into a formula (`ws_calc_local_name()`); German writes `20%`, `12,5%` and SUM.
- Turkish: `15.000` is fifteen thousand, `1.250,50` has decimals, `1.5` (dot not before three digits) is one and a half. One comma per figure, so `SUM(1,2,3)` is `SUM(1,2; 3)`.
- Turkish: a comma after a dot that groups no thousands separates arguments: `ROUND(6.44,1)` is 6.4, `IF(Mark>=6.5,1,0)` has its pass mark at 6.5. Until #23228 they read 644.1 and 65.1 in silence, so a formula written the English way gave a wrong figure and no error.
- A mark groups thousands only after a first group of one to three digits without a leading nought: Turkish `0.250` is a quarter and `1234.567` keeps its decimals, English `0,250` is a quarter (a syntax error inside a formula). Until #13602 they read 250, 1234567 and 250.
- English: a dot is the decimal. A comma groups thousands outside every bracket and inside a plain bracket (`(1,250.50 + 100) * 2` 2701, `SUM((1,000), 2)` 1002); directly inside a function's bracket it separates arguments: `MAX(10,20)` 20, `SUM(1,2,3)` 6, `IF(1>0,5,6)` 5, `SUM(1,000)` 1. `1,5` outside a function is a syntax error.
- `;` separates arguments in both languages; `, ` (comma and space) too, also in Turkish.
- The same reader works formula columns of workflow tables (`ws_wtable_formula_values()`), hesap blocks and Markdown table `=` cells.
- A stored formula is read by the panel's mark on every page (`ws_calc_panel_marks()`, #23035): a table on the English page of a Turkish site showed an empty cell for `Area * 0,385`, and a German page of an English site read `2.137` as 2137.

## What is a leading %?
- A `%` where a value is due (start, after an operator, `(` or `;`) followed by a figure is part of it: `%20` is 0.2, as `ws_calc_format_percent()` writes Turkish shares. After a value `%` stays that value's percent sign (`20%`).

## Where may a sign stand?
- Before the figure, a currency mark or a leading %: `-$12.50` (as `ws_calc_format()` writes it), `$-12.50`, `-₺1.250,50`, Turkish `-%20` are all read by `ws_calc_number()`; two signs are text (#12501).
- `ws_calc_format_percent()` writes a negative Turkish share `-%20` (it wrote `%-20`).

## Which currency marks does a cell drop?
- `ws_calc_number()` drops ₺ TL TRY $ USD € EUR £ GBP ¥ JPY before or after the figure: the marks `ws_calc_format()` writes before a figure ($ € £ ¥) all read back.

## What does an "=" line do with a mark it cannot read?
- `ws_calc_inline()` collects `%?figure%?`; a lone `%` or a figure `ws_calc_number()` cannot read (`1.2.3`) makes the line `syntax` instead of being dropped (it used to drop `%`, so `1.000 * %20 =` gave 20.000).
- Its `source` writes the figures the site's way (`1000 + 0,125` in Turkish), since the formula reader reads them so.

## How is a half rounded?
- `ws_calc_round()`, used by `ROUND` and `ws_calc_format()`: `3 * 2.675` is 8.03, as the invoice line and a spreadsheet have it. A bare `round()` on PHP 8.4 and newer gives 8.02 (#23035).

## How is it tested?
- `tests/workspace_calc_numbers_test.php` runs each case on both sites through `ws_calc_decimal_comma(true|false)` and `ws_calc_turkish()`, the setters the functions take for tests; `test_workspace_calc_numbers_german_site` the comma without Turkish.
