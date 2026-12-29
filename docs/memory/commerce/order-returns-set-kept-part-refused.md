---
name: order-returns-set-kept-part-refused
description: A set's part the buyer kept cannot be returned later: why the second return is refused, what staff and the buyer read, where the line's kept_part comes from
module: return_sent
---

## Can a kept part be returned later?
- No: the set's one unit is used up by the first return. The refusal says so (#23049); before, it read "at most 0 can be returned" and nobody knew why.
- The money of the kept part can still be given back by hand; the suggestion of the first return had left it out ([[order-returns-set-kept-amount]]).

## Who reads what?
- Staff (`pg_return_kept_part_text()`, with the names before it `pg_return_kept_part_names()`, `kept_part` = `staff`): the part can be refunded by hand. Behind "at most … can be returned", behind "Nothing on this order can be returned", and under the lines of Record a Return where the set has nothing left. The Workspace assistant and the API pass the same words on.
- A buyer in My Account, or an app held to the customer's rules (`buyer`): contact the shop. In the return form the set's cell says it in short instead of "Already in a return".
- The API's error code stays `lines`.
- A plain line, or a set nobody kept a part of, keeps its sentence.

## Where does it come from?
- `kept_part` of a line of `pg_return_order_lines()`: a return that holds the line has a row with `kept_quantity` above 0 ([[order-returns-set-parts]]). One read an order, and only when a return holds one of its lines.
- Goods given back to the customer delete those rows, and the line can be returned again.

Tests: `tests/returns_kept_part_refusal_test.php`.

Related: [[order-returns-set-parts]], [[order-returns-only-what-was-sent]], [[order-returns-customer]]
