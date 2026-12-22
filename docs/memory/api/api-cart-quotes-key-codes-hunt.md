---
name: api-cart-quotes-key-codes-hunt
description: Bug hunt of the external API's cart quotes and key codes (2026-12-22, #17705): a date in milliseconds, a price on a quote's line; what read clean, what was left
module: cart_quotes
---

## Which area and files?
- `includes/api/resources/cart_quotes.php`, `includes/api/resources/key_codes.php`, their rows in `api_schema()`, `tests/api_cart_quotes_test.php`, `tests/api_key_codes_test.php`.

## What was fixed?
- `expires_on` of a key code and `valid_until` of a cart quote sent as a timestamp in milliseconds made a code or a link that never ends, answered 200 or 201 (`commerce/key-code-form-checks.md`, below).
- A `price` on a line of POST /cart-quotes was dropped in silence (below).

## What does POST /cart-quotes refuse by itself?
- A line with a field a line does not have (`price`): 422 `lines`, "… a field called lines.price" (`api_cart_quote_lines_unknown_field()`). A quote keeps no price; before #17705 the price was dropped with 201 and the customer paid the catalogue's. `name` and `short_description` are taken unused, so a read quote's lines can be sent back.
- A `valid_until` that is no day `pg_cart_quote_until()` reads (a timestamp in milliseconds, year 58967): 422. Before #17705 it became 0, a link without an end.

## What read clean?
- Key codes: the four states against `pg_key_code_active()` and their filter, the search's escaping, the cursor, own code against key codes and offers, the generator, a code sent back unchanged, 50-character limits against the columns, `enabled=false` and emptied notes, the rehearsal below every check, the scopes behind the store switch and the commerce right.
- Cart quotes: the state filter against `pg_cart_quote_state()`, the contact's reach for a user-role owner, products in the Recycle Bin, the link in the two answers that make it only and out of the Idempotency-Key record, cancel and new link racing the last day, the events, lines read in one query.

## What was left?
- Nothing on dates: the shared date reader (`api_time_split()`) refuses a timestamp in milliseconds with 422 on every `datetime` parameter, gift cards' `expires_on` among them (#17692, PR #17789; `api-datetime-end-bound.md`).
- `valid_until` past 2106-02-07 is kept as that day (the column is an unsigned 32-bit number); the answer shows the kept day.

Related: docs/memory/commerce/cart-quotes-hunt.md, docs/memory/commerce/key-codes-hunt.md
