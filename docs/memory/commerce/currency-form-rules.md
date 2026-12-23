---
name: currency-form-rules
description: What the currency create/edit screens refuse (the base, a market's currency, codes), how a new base rebases the rates, how the currency list sorts
module: ecommerce
---

## Can the base currency be deleted or switched off?

No (#5699). Without a `currencies.base = 1` row `init.php` falls back to
`USD` / `$`, so every price and payment would switch currency silently.
`edit_currency.php` refuses both with `pg_currency_form_delete_error()` and
`pg_currency_form_base_error()`; the base currency's form shows the switch
on and disabled (a hidden field posts 1) and no Delete button. The base
moves by making another currency the base.

## Can a currency a market is priced in be deleted or get another code?

No (architect, 2026-12-02, after the hunt of PR #12920; follows `workflow/decisions-made-product-125.md`: a market is never left priced in a currency nobody chose). Before, its visitors were priced in base while the Markets screen named the old code.
- Every market counts, enabled or not: a disabled market keeps its currency, sells in it once switched on, and the Markets screen would not save it until another currency was picked.
- The error names the markets and the way out: on the Markets screen give them another currency, or delete them. A code changed only in case is not refused.
- `pg_store_currency_market_refusal($id, $new_code)` (null for a delete) reads the markets; `pg_store_currency_markets_naming()` and `pg_store_currency_market_error()` are pure (`includes/fn/store_currencies.php`). Edit Currency (Delete and Save), the list's quick edit of Code and the API ask it.

## What happens to the rates when another currency becomes the base?

They are rebased in the same save, no wait for the next refresh: each rate divided by the new base's old rate, rounded (never cut) to eight decimals, the new base 1; the old base gets 1 / that rate. `pg_store_currency_rebased_rates()` (pure) works them out, `pg_store_currency_rebase()` writes them from `pg_store_currency_save()`, announces `currency.updated` for each moved rate and queues supplier feeds in a moved currency, as a refresh does.
- A rate the column cannot keep on the new base (above 9,999,999,999 or under 0.00000001) keeps its old value; Edit Currency's save says so on the list (`pg_store_currency_rebase_unwritten()`).
- A new currency created as the base has no old rate to divide by: nothing is rebased, the refresh does it.
- Tests: `tests/store_currency_market_rebase_test.php`.

## When is a new base refused?
- While a move to another base is open: `base-currency-move-job.md`.

## What does a new base currency not do?
- A shop with orders or balances is asked first (`base-currency-move-door.md`). Otherwise it converts no stored amount: product prices, shipping rates, offers, gift card balances and placed orders without a currency of their own keep their figures and read in the new base.
- In a shop that is not asked `pg_store_currency_base_move_note()` says so: in the form while Base is ticked, as a warning after Create or Save, as the list's toast after a quick edit of Base (`tests/currency_base_move_note_test.php`).
- The API and an assistant's card say nothing. Subscriptions keep their own currency (`subscriptions-market-currency.md`).

## Which codes are accepted?

Three Latin capitals (ISO 4217): `pg_currency_form_code()` trims and
upper-cases the post, `pg_currency_form_code_error()` refuses anything else.
The column is `varchar(3)`, not in strict mode: a longer code would be cut
silently (a second `USD`).

## Which way does the exchange rate go?

Units of this currency per 1 base unit (USD on a TRY store: 0.02002). The
form says so under the box; the list shows the reverse. A rate above
9,999,999,999 (`PG_STORE_CURRENCY_RATE_MAX`, `commerce/currency-rate-eight-decimals.md`)
is refused, not cut.

## How does the currency list sort?

`pg_currency_list_sort()` re-sorts the rows in PHP by the sort levels: the
name by `pg_currency_label()`, the symbol by its decoded character, both
with `pg_geo_label_compare()`, as the screen shows them.
