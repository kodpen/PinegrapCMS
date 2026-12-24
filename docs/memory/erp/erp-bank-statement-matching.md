---
name: erp-bank-statement-matching
description: ERP bank statement matching: which till movements a line matches, cancels left out, undoing a match, which tills take a statement.
---

## How is a statement built once?
- `erp_bank_statement_build()` claims the statement (`SELECT status … FOR UPDATE`, still `mapping`) and adds, counts and matches its lines in one transaction; the delete takes the same row lock first. It then locks the bank account row, so two statements of one account never match one movement twice, and a failed line insert rolls the build back. Before (bug hunt, 2026-11-26) a second Take the lines in from another tab added every line again under other columns, or set the line count to 0.

## How is a line matched?
- A till movement on the same till, same direction and amount, within ±3 days and not yet used by another line. `erp_bank_statement_match()` asks `erp_bank_statement_pairs()`, which pairs the whole statement at once (`erp_bank_pair_lines()`: as many lines as can be, then the fewest days apart): [[erp-card-money-hunt]].
- A line opened again asks for one movement, the nearest date: `erp_bank_line_movement()`.
- A movement recorded after the lines were taken in is matched from the screen: Match it, or Match N line(s) to the books.
- A cancel row (`doc_type = 'cancel'`) and the movement it cancels (`doc_id`) are no candidates. Before (#5584) a line matched them and was never recorded.
- "Not this movement" (`erp_bank_line_unmatch()`) puts a `matched` line back to `new`; a `recorded` one stays, unless its movement was cancelled since.

## What happens when a line's movement is cancelled afterwards?
- `erp_bank_statement_lines()` reads `cash_cancelled` (a `cancel` row whose `doc_id` is the line's `cash_id`). The screen says "The movement was cancelled, so this bank line is not in the books." and offers Record again on a recorded line (Not this movement on a matched one); both go through `erp_bank_line_unmatch()`, which reopens a recorded line only when that cancel row exists. The rule is `erp_bank_line_reopenable()`.
- Before (bug hunt, PR of 2026-11-26) a receipt, payment or expense cancelled after its line was recorded left the line recorded for good: the bank showed the money, the books did not, and the line could not be recorded again.
- When the payment was entered again (same till, way and amount, within three days), the screen says "The movement was cancelled, but the books have another one of this amount." and the button is Match it: `erp_bank_line_unmatch()` moves the line to that movement (`erp_bank_line_rematch()`). Before #18843 the line went back to the open lines with a suggestion, and recording it counted the money twice.
- Nothing reopens a line by itself: the operator decides whether the money is recorded again.

## Which tills take a statement?
- Only `erp_bank_statement_kinds()` (`includes/erp/bank_import.php`): bank, card terminal, credit card; the upload list (`erp_bank_statements.php`) and `erp_bank_statement_upload()` both ask `erp_bank_statement_kinds_sql()`. Before (#5586) a cash drawer or a cheque portfolio could take a statement, and its lines matched and were recorded on that till.

## Why does the scroll box hold a combobox's select?
- `.pg-combobox-native` is `position: absolute`; in a `.table-responsive` that is not positioned, its containing block is outside the scroll box, so the overflow does not clip it and the page grew sideways on a phone (#5585, the Record form at 375 px). Every `.table-responsive` is `position: relative` in backend.src.css since #9079 (`ui/scrolling-table-hidden-text.md`).

Tests: `tests/erp_bank_statement_bugs_test.php`, `tests/erp_bank_statement_cancelled_test.php`.
