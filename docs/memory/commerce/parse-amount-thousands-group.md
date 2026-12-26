---
name: parse-amount-thousands-group
description: How pg_parse_amount() reads one mark with three digits after it: a thousands group only after 1–3 digits with no leading zero, so 0,025 and 1234.567 are decimals (#15144)
module: ecommerce
---

## When is one mark with three digits after it a thousands group?
- Only when the digits before it match `^[1-9][0-9]{0,2}$` (sign kept aside) and the mark is not the site language's decimal mark: `1.234` on a Turkish site and `12,345` on an English one are 1234 and 12345.
- Otherwise it is the decimal mark, whatever the language: `0,025`, `,025`, `00.025`, `1234.567`, `-0,025` read as 0.025, 0.025, 0.025, 1234.567, -0.025.
- Unchanged: both marks present (the last one is decimal), a mark seen twice (groups), one or two digits after a single mark (decimal).

## What was the symptom?
- #15144: `0.025` typed on a Turkish panel (or `0,025` on an English one) was read as 25, and `1234.567` as 1234567. Every box read through `pg_parse_amount()` / `pg_normalize_amount()` with no input mask took it 1000× too high: list quick edits of `money` and `decimal` columns, the cart's donation boxes, supplier and settings amounts.

## Where are the twins?
- `pg_currency_form_rate_decimal()` (the exchange rate box's own pre-pass from #15136) was removed: `pg_currency_form_exchange_rate()` calls `pg_normalize_amount()` again.
- `assets/js/pg_typed_amount.js` (`window.pgTypedAmount(text, separators)`, null when no digit) is its JavaScript twin for the panel scripts that send figures as JSON: the offer editor (`inputToCents()`) and the contact group rules. A new script loads it, never a copy.
- The designer's `_sdCondFigureNumber()` (`style_designer.src.js`, the editor's twin of the system widget value conditions) follows the same rule. `tests/fixtures/widget_condition_vectors.json` holds the language-free three-digit cases (`0,025`, `00.025`, `-0,025`, `1234.567`), checked on the server and on the twin with each decimal mark; `1.500`-style figures, which the language decides, stay out.
- The price boxes refuse a third decimal read this way: [[typed-price-one-reading]].
- `add_order.js` `parseAmount()` has its own rule (decimal only with one or two digits after the last mark).

## Tests
- `tests/parse_amount_test.php`; `tests/widget_conditions_test.php` and `tests/widget_condition_eval_test.php` read the shared vectors; `tests/currency_form_test.php` `test_currency_form_rate_with_the_other_decimal_mark` still passes through the plain path.
