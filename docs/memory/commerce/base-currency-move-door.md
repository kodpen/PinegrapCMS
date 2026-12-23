---
name: base-currency-move-door
description: The base currency move's door (BC6): when a changed base is asked about, the two answers, the one function behind every save, what refuses a move, a failed or killed save, the progress card
module: base_move_door
---

## When is a changed base currency asked about?
- When the base's code changes (another currency made the base, or the base currency given another code) and the shop has an order that is not a cart, a gift card, store credit, an ERP document or a till movement. A shop with none of these saves without a question.
- "From today we trade in the new currency" (`move`) starts the move; "The currency was wrong all along" (`correction`) saves without a conversion, as before. Without an answer nothing is saved.

## Which function starts a move?
- `pg_base_move_save()` in `includes/fn/base_move_door.php`, called by Create and Edit Currency, the list's quick edit and the API. `pg_store_currency_save()` itself refuses a change of the base that is asked about and carries no answer, so no caller can pass it by.
- The list's quick edit and the assistant's card carry no answer: they are refused with the way to Edit Currency. The API takes it as `base_change` (422 without it); on a screen the move also needs its confirmation box.
- After the save it runs the job for up to `PG_BASE_MOVE_SAVE_SECONDS` (15) in the request, the part a sale waits for first; what stops it is said on the screen.
- The whole save runs under one named lock: of two tabs one starts the move, the other reads that one is under way.

## What refuses a move before it starts?
- A rate that is missing or 0; a new code no saved currency has (a currency created as the base, the base given another code): it has no rate; `config_text` or `currencies` not InnoDB (the reason names Database Engine); a database that waits for its upgrade. The other answer stays open.
- The rate shown is posted with the answer: when it has changed since, the question is asked again.

## What happens when the save fails after the move was opened?
- The currencies are written in one transaction. A write that fails rolls it back and the save removes the move's record and its copy: the shop sells on at once.
- A save that was killed leaves a record whose base was never written, and no lock. Whoever meets it next (a held sale, the job, a save, Edit Currency) sees that the lock is free and removes it, without the 10 minutes' wait.

## What is refused while a move is open?
- Another change of the base, deleting either currency, another code or rate for the old one, each with its reason. A rate refresh that began before the change of the base writes nothing.

## Where is the move seen?
- Edit Currency of the base: `pg_base_move_card()` shows the parts and how far each is, "Go On Now" (the page then presses it again until the end) for a site whose scheduled job does not run (15 minutes without a run, said before the answer too), and after the end what was converted and what to look at by hand. The bell's notice opens it.

## How was it tried? (2026-12-23, sandbox, MariaDB)
- 1,500 orders, 300 cards, 400 invoices, 300 till movements: both answers, no answer, a forced failure at each write, the save killed before and after the base was written (then the job: the same figures as in one go), two sessions at once. A move takes about 1 second.
- Not tried: MySQL, a refund or renewal at a payment service.

Tests: `tests/base_move_door_test.php`.

Related: docs/memory/commerce/base-currency-move-job.md, docs/memory/commerce/base-currency-move-sums-told.md, docs/memory/commerce/base-currency-move-sale-held.md, docs/memory/commerce/currency-form-rules.md
