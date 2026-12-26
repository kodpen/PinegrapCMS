---
name: erp-return-running-repeat
description: A return of an invoice that a running repeat wrote or started from names that repeat, its next date and the way to it; which invoices are recognised and what is not covered
---

## What does a return say of the repeat its invoice belongs to?
- After Create the Return, the return's screen warns: "Repeating invoice PGF… still runs and is written next on …. If this return ends the agreement, stop the repeat there.", with a link to the source invoice's "Repeat this invoice" card (#20492).
- Nothing is stopped or refused: a return may be for a part, or for a mistake, while the agreement goes on.
- Symptom it fixed: a customer who left in the middle of a quarter got the rest back and was billed the next quarter by the repeat, which nothing on the return had mentioned.

## Which invoices are recognised?
- The repeat's source invoice and the one it wrote last (`erp_invoice_recurrence_reaching()`). An older invoice of a repeat carries no link back to it, so its return says nothing.
- A repeat whose source was cancelled is not named: its next run stops it.

## What is not covered?
- A return opened from an order's documents card goes back to the order and shows no such line; an order's invoice is hardly ever repeated. The API's return does not name the repeat.

Tests: `tests/marina_year_hunt_test.php`.

Related: docs/memory/erp/erp-recurring-documents.md, docs/memory/erp/marina-year-hunt.md
