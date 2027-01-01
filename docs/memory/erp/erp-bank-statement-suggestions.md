---
name: erp-bank-statement-suggestions
description: ERP bank statement suggestions worked out once per statement (erp_bank_statement_suggestions): one line per open invoice, the per-line buttons, the count and Record the N suggested lines.
---

## Which lines get a suggestion?
- `erp_bank_statement_suggestions($lines)` works them out once for the whole statement: every new line outside the locked books, asked through `erp_bank_line_suggestion()`; one open invoice goes to one line ([[erp-bank-line-invoice]]); an account alone can go to several. The per-line Record for buttons, the count of Record the N suggested lines and that bulk action all use it, the bulk computing it before the first record.
- A line whose money the books already have (`erp_bank_statement_pairs()`) gets none: it is matched instead ([[erp-card-money-hunt]]). Nor does one for an account alone, dated on or before its opening balance ([[erp-start-mid-year-hunt]]).
- Before, each line was asked alone: two lines of one amount both offered the one open invoice, the bulk counted 2, recorded 1 and said "0 could not be", and the second line's button said "That invoice is already closed." Now a line the bulk could not record is named (date, amount, reason) in the notice.

## How is an account's name found in a line?
- `erp_bank_line_account()` picks the account: a tax number only as a whole run (ten digits, or eight characters with a letter, as ATU12345675), else the names found. A name inside a longer one ("Yılmaz İnşaat" in "Yılmaz İnşaat Ticaret") counts only where it also stands outside it.
- One account left is the answer; several, of one name or of different names, give none by name. A passive account counts as one of them and is never suggested itself: the money of a member who left went to an active namesake.
- Before, the longest name took the line whatever else it named: "Ayşe Demir / Kaya Mobilya" went to the longer name, and Record the N suggested lines put the money there. A tax number still goes before every name, another account's name beside it too.
- The site's own account (its title is the Organization Name, which is the seller's title on an invoice too, or its tax number the seller's) is left out where another account is named: a transfer line names the sender and the receiver. Named alone it is the answer. An own account under another spelling without the tax number, or a bank, counts as any account.
- It hands back every account the words may mean (`accounts`, the passive ones too). Where there are several, only an open invoice of theirs is looked for: exactly one of the line's amount and direction, and of an active account, is suggested with its own reason; two, none or a passive account's give nothing.
- Before, such a line was read as one that names nobody: the one open invoice of the amount was offered though it was a third account's, and Record the N suggested lines posted the money there.
- The line's words and the account's name are folded alike with `erp_bank_name_fold()` before `erp_bank_line_names()` compares them: `pg_list_search_fold()` (İ, I, ı, i one letter), then every accent off (`pg_transliterate_to_ascii()`: "LEFEVRE" is "Lefèvre"), full stops after letters away; a name of at least six letters must stand as whole words ([[erp-bank-name-whole-words]]).
- Before, `mb_strtolower()` turned `İ` into i + U+0307 and `I` into i, so a capitals line never named its account.
- The line's hash key (`erp_bank_line_key()`, erp-bank-statement-lines) keeps `mb_strtolower()`: stored hashes depend on it.
- A shared invoice is also found by what its unpaid orders come to (`erp_bank_open_shared_invoices()`).

What one line suggests (tax number, name, the one open invoice of this amount, of the named accounts where it names some): `erp_bank_line_suggestion()`, erp-receipt-not-for-return. What the lines read together: [[erp-forecast-and-bank-statement-reads]]. Tests: `tests/erp_bank_import_test.php`, `tests/erp_bank_statement_steps_test.php`, `tests/erp_bank_name_fold_test.php`, `tests/erp_bank_line_several_accounts_test.php`.
