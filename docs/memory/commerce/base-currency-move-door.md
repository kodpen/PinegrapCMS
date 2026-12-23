---
name: base-currency-move-door
description: The base currency move's door (BC6): when a changed base is asked about, the two answers, the one function behind every save, what refuses a move, a failed or killed save, the progress card
module: base_move
---

## When is a changed base currency asked about?
- When the base's code changes (another currency made the base, or the base currency given another code) and the shop has an order that is not a cart, a gift card, store credit, an ERP document or a till movement. A shop with none of these saves without a question.
- "From today we trade in the new currency" (`move`) starts the move; "The currency was wrong all along" (`correction`) saves without a conversion, as before. Without an answer nothing is saved.

## Which function starts a move?
- `pg_base_move_save()` in `includes/fn/base_move_door.php`, called by Create and Edit Currency, the list's quick edit and the API. `pg_store_currency_save()` itself refuses a change of the base that is asked about and carries no answer, so no caller can pass it by.
- The list's quick edit and the assistant's card carry no answer: they are refused with the way to Edit Currency. The API takes it as the field `base_change`.
- The whole save runs under one named lock: of two tabs one starts the move, the other reads that one is under way.

## What refuses a move before it starts?
- A rate that is missing or 0, a new base that is not saved among the currencies yet, a table the job relies on that is not InnoDB (the reason names Database Status), a database that waits for its upgrade.
- The rate shown is posted with the answer: when it has changed since, the question is asked again.

## What happens when the save fails after the move was opened?
- The currencies are written in one transaction. A write that fails rolls it back and the save removes the move's record and its copy: the shop sells on at once.
- A save that was killed leaves a record whose base was never written, and no lock. Whoever meets it next (a held sale, the job, a save, Edit Currency) sees that the lock is free and removes it, without the 10 minutes' wait.

## What is refused while a move is open?
- Another change of the base, deleting either currency, another code or rate for the old one, each with its reason. A rate refresh that began before the change of the base writes nothing.

## Where is the move seen?
- Edit Currency of the base: a card with the parts and how far each is, "Go On Now" for a site whose scheduled job does not run, and after the end what was converted and what to look at by hand.

Tests: `tests/base_move_door_test.php`.

Related: docs/memory/commerce/base-currency-move-job.md, docs/memory/commerce/base-currency-move-sums-told.md, docs/memory/commerce/base-currency-move-sale-held.md, docs/memory/commerce/currency-form-rules.md
