---
name: base-currency-overview
description: Start file for the base-currency-* files: a changed base currency of the shop, its decisions, the count of stored amounts, the move job and its parts, which file holds what
module: base_move, store_currencies
---

## What is it?
- The base currency is the one prices, orders, balances and the ERP's figures are kept in. Making another currency the base (Edit Currency, the currency list's quick edit, the API) rebases the rates (`currency-form-rules.md`); a shop with orders or balances is asked first which case it is.
- The move (#18273) is the job that carries the recorded amounts of a shop that has sold over to the new base. It starts with the answer "From today we trade in …" on the save: `base-currency-move-door.md`.

## Which decisions bind it?
- `workflow/decisions-made-product-290.md` (owner, 2026-12-23): the save asks whether the currency was wrong all along or the shop moves to a new one, what each answer does, one rate for every record, no column and no table.
- What the move converts and what it leaves : prices and settings `workflow/decisions-made-product-293.md`, the ERP `decisions-made-product-294.md`. The rules every part keeps: `base-currency-move-rules.md`.

## Which file lists the amounts?
- `base-currency-amounts.md` is the map: how the count was made, what is not known, where a conversion with `round()` loses something.
- Records of the past: the shop's `base-currency-amounts-past-shop.md`, the ERP's `base-currency-amounts-past-erp.md`.
- Balances: `base-currency-amounts-balances.md`. Catalogue: `base-currency-amounts-catalogue.md`. Settings with an amount: `base-currency-amounts-settings.md`.
- Code that looks at the base's code on a past record: `base-currency-amounts-readers.md`. What a sandbox printed before and after a change: `base-currency-amounts-tried.md`.

## Which file holds the move?
- The door (`includes/fn/base_move_door.php`): the question on the save, its two answers, the progress card: `base-currency-move-door.md`.
- The frame (`includes/fn/base_move.php`): its record in `config_text`, how it is started, how every row is written once, when a change of the base is refused: `base-currency-move-job.md`.
- Balances (`includes/fn/base_move_balances.php`): gift cards, store credit, commissions, and every way of spending them meanwhile: `base-currency-move-balances.md`.
- A card short only by the move's rounding: `base-currency-move-card-rounding.md`. An order priced before the move and completed after it, its currency and its commission (`includes/fn/base_move_in_flight.php`): `base-currency-move-in-flight.md`.
- Orders (`includes/fn/base_move_orders.php`): the old code and rate on an order, a third currency's rate, carts with a payment under way: `base-currency-move-orders.md`.
- The ERP (`includes/fn/base_move_erp.php`): base figures and rates of documents, ledger and tills, who is refused meanwhile: `base-currency-move-erp.md`, by the rules of `erp/erp-base-currency-move.md`.
- Catalogue: the rule `base-currency-move-catalogue.md`, the work `base-currency-move-catalogue-job.md`. Settings: the rule `base-currency-move-settings.md`, the work `base-currency-move-settings-job.md`.
- Figures left in the old base and their readers: `base-currency-changed-hunt.md`; a paid commission set back: `commission-set-back-after-move.md`.
- Visit totals, customer figures, and the list of what a move converts, leaves and what is looked at by hand: `base-currency-move-sums-told.md`.

## How is a new part added?
- By `base-currency-move-parts.md`: a name in `pg_base_move_parts()` and a module `base_move_<name>.php` that plans its writes and makes none itself. Its rows are looked up in the count's files above; its own memory file `base-currency-move-<name>.md` is added to this one.

Related: docs/memory/commerce/currency-form-rules.md, docs/memory/commerce/order-charged-currency.md, docs/memory/commerce/markets-overview.md
