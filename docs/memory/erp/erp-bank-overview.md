---
name: erp-bank-overview
description: Start here for ERP bank statements: from the uploaded file to a recorded line, which file holds which step, and the rules every step keeps
---

## Which steps does a statement go through, and where is each written?
1. Reading the file (CSV, workbook, its separator, amounts): [[erp-bank-statements]]; its dates: [[erp-bank-statement-dates]].
2. "Which column is which", the guess and the preview: [[erp-bank-statement-column-guess]]; the last statement's columns: [[erp-bank-statement-remembered]].
3. Which way the money went, and the running balance that holds the taking in: [[erp-bank-statement-money-side]]; a letter in the amount's own cell or on the balance: [[erp-bank-statement-letters]].
4. Lines in another currency, left out and named: [[erp-bank-statement-currency]], [[erp-bank-statement-currency-places]].
5. The lines, each once, and recording one: [[erp-bank-statement-lines]].
6. A line the books already have: [[erp-bank-statement-matching]].
7. The account and invoice a line suggests: [[erp-bank-statement-suggestions]].
8. Deleting a statement: [[erp-bank-statement-delete]].

## Which rules does every step keep?
- Nothing is booked before a person says so: the upload keeps the file, the column screen writes nothing, a line posts only when it is recorded.
- What the file leaves open (a date's order, the decimal mark, the side of the money) is asked, never assumed.

## What has a hunt read already?
- [[erp-bank-statements-hunt]]; files of several countries: [[erp-bank-statements-hunt-files]].
