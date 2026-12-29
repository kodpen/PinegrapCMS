---
name: erp-bank-name-whole-words
description: A bank line names an ERP account only where the account's name stands as whole words (erp_bank_name_places()); what joins a word, what a boundary is, which glued texts are no longer suggested
---

## When does a name count in a bank line?
- Where it stands as whole words: `erp_bank_name_places($words, $name)`, both folded with `erp_bank_name_fold()`. `erp_bank_line_names()` and `erp_bank_names_standing()` both read their places from it.
- A letter joins a letter and a digit joins a digit. A digit beside a letter, a mark, an apostrophe, a space and the line's end are boundaries: "4711YILMAZ INSAAT", "FAST KAYA MOBILYA/ODEME" and "MARKET'IN" name their accounts.
- A full stop after a letter is read away on both sides, as banks leave it out: "Ltd. Şti." is "ltd sti", "A.Ş." is "as". One after a digit stays. Until PR #22797 "CINAR YAPI LTD STI" named nobody.
- A name that itself starts or ends in another mark needs no boundary on that side.

## What did it fix?
- "Market" was found in "POS SUPERMARKET ODEME" and "Kaya Mobilya" in "KAYA MOBILYACILIK": Record for Market stood on the line, and Record the N suggested lines posted the money there (#20793).

- "Daire 4" was found in "DAIRE 49" when no account of that name was on file, so the line offered to record another flat's dues for Daire 4 (#23098). "DAIRE 4B" and "DAIRE 4-ARALIK" still name Daire 4.

## What is no longer suggested by name?
- A name the bank glued to a word: "EFTYILMAZ INSAAT". It is read as a line that names nobody, so the one open invoice of its amount may still be offered.
- A name the bank cut short ("YILMAZ INSAAT TIC" for "Yılmaz İnşaat Ticaret") was never found and is not now.

Tests: `tests/erp_bank_name_fold_test.php`.

Related: docs/memory/erp/erp-bank-statement-suggestions.md
