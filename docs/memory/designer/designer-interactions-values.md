---
name: designer-interactions-values
description: How an interaction's number fields and Repeat read a value that is not a plain number or bool (pg_fx_number(), the editor's twin), alike in the editor and on the page.
module: designer_fx
---

## Which values does a number field of props._fx read?
- An int, a finite float, or a decimal text: optional sign, digits with an optional fraction, an optional exponent, blanks (space, tab, line breaks, vertical tab, form feed) around it. `'1e3'` is 1000, `' 250 '` is 250, `'.5e2'` is 50.
- Anything else takes the field's default: a hex, binary or octal text (`'0x10'`, `'0b11'`, `'0o7'`), `'Infinity'`, a word, a bool, a list, and a text past any float (`'1e400'`).
- `pg_fx_number()` (`includes/fn/designer_fx.php`) spells the rule out instead of `is_numeric()`, so PHP 7 and 8 read a trailing blank alike; `_sdFxNormalize()` keeps the same expression instead of `Number()` alone.

## When is Repeat on?
- Off for false, 0, `'0'`, `''`, null and an empty list or object, as PHP's `empty()` reads them; on for any other value. The editor's twin reads it the same way.

## What did this fix?
- The editor read `'0x10'` as 16 and a Repeat of `'0'` as on, while the published page used the default and had Repeat off: an interaction typed into the code view or brought in by an import showed one way on the canvas and another on the site.
- Tests: the twin cases and `test_designer_fx_loose_values()` in `tests/designer_fx_test.php`.
