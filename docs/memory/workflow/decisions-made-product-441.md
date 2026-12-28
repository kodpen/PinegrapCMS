---
name: decisions-made-product-441
description: Decisions made, product part 441 (2026-12-28): correcting an account's opening balance; what the lines of an opening balance hold and who reads them
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-440.md`.

## May an opening balance typed wrong be corrected? (architect, 2026-12-28, hunt #22797)
- Yes, on the Opening balances screen: the amount, date and side of an account's opening line may be changed while no payment is allocated to it. The log line holds the old and the new amount, date and side and who changed it.
- Refused while the period lock covers the line's old or its new date, by the check the till's opening balance asks (`erp-till-opening-lock.md`). Once something is allocated, the refusal says what to undo first.
- A line the import wrote is changed the same way. No schema; 2026.11.0 if green by 2026-12-30, else the version after.

## What do the lines of an opening balance hold, and who reads them? (architect, 2026-12-28; the owner's yes: `decisions-made-schema-140.md`)
- Each line: the old document's number, its date, its due date, amount and side. The number is free text, never part of this program's own numbering, and no e-document is sent for it.
- The account's opening balance is the lines' sum. An account with one amount and no lines stays as it is: no data step for running sites.
- Aging, reminders, the reconciliation letter and the account's statement read each line by its due date and show its number. A payment is allocated to a line as to an invoice; a line is corrected as the entry above says.
- Until it lands, the screen says in one sentence that the balance ages from its own date.

Related: docs/memory/erp/erp-till-opening-lock.md, docs/memory/erp/erp-order-paid-invoice-open.md
