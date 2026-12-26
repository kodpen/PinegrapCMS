---
name: erp-bank-statements-hunt
description: Bug hunt of the ERP bank statements (2026-12-17): amounts with T.L., the account a line names, a failed line insert, two builds of one bank account; what read clean.
---

## Which amount read a hundred times too large?
- One followed by a currency written with dots: `1.234,56 T.L.` or `1.234,56 TL.` read 123.456,00, since the last dot was taken as the decimal separator. `erp_bank_amount()` now reads separators only inside the number (from a `,`/`.` right before its first digit to its last digit); the sign is still read around it.

## Which account does a line name?
- `erp_bank_line_account($words, $accounts)` (pure), asked by `erp_bank_line_suggestion()`: a tax number of at least ten digits, or of eight characters with a letter, only as a whole run in the words, else the one account whose name is found (`erp_bank_line_names()`), a name inside a longer one left out ([[erp-bank-statement-suggestions]]). Two accounts with that tax number, or two named, name none; a passive one counts and is never suggested.
- Before, the first account in the list won: "Yılmaz İnşaat" took a line of "Yılmaz İnşaat Ticaret", and the tax number was looked for in all the line's digits joined (inside an 11-digit number, across IBAN groups). Record the N suggested lines then posted the money to the wrong account.

## What does a build do on a failed line insert?
- `erp_bank_statement_build()` rolls back and shows the database error. Before, the failure counted as "skipped (taken in before)" and the statement was committed without the line, so the line was silently missing from the books' check.

## Can two builds match one movement?
- No: the build locks the bank account row (`erp_cash_accounts … FOR UPDATE`, as `erp_cash_post()` does) before reading or matching lines. Before, two statements of one bank account built at once both saw a movement as free and matched it to a line each.

## What read clean?
- Delete (statement then lines locked, refusal for recorded/matched), record claim (`FOR UPDATE` on `new`), unmatch/reopen rule, suggestion invoice spread, lock skip in the bulk, CSRF and escaping on both screens, `heading_description` escaped by `pg_page_shell()`.

## What was left?
- Line actions (`record`, `unmatch`, `ignore`) take any `line_id`, not only one of the statement in the URL; same right either way, so no gate is missing.
- `0,005` and `12,3456` (three or more decimals) read as thousands only where no decimal mark is known ([[erp-bank-statement-column-guess]]). A `B`/`A` (debit/credit) letter in the amount's own cell is not read as a sign; one in a column of its own is ([[erp-bank-statement-money-side]]).

Tests: `tests/erp_bank_statements_hunt_test.php`.
