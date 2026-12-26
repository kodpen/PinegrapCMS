---
name: address-columns-joined-exactly
description: A query that puts two e-mail address columns together (contact groups, surveys, MailChimp opt-outs, campaign figures) compares them exactly: pg_email_address_columns_sql()
module: pasted_address
---

## How does a query compare two address columns?
- By `pg_email_address_columns_sql($column, $other)` (`includes/fn/pasted_address.php`), in a join and in an `EXISTS`: letter case does not count, an accent does, as [[social-sign-in-address-match]] says for a given address. The plain comparison stays beside the exact one for the index.
- A domain is compared as it is stored. Addresses are stored in the xn-- form ([[email-address-one-spelling]]); an old row whose domain is in letters does not meet its xn-- form in a join, as before.

## What if the subquery compares with an address of the outer query?
- By `pg_email_address_outer_sql($column, $outer, $id)`, which also names the outer row's id (#20466). MariaDB remembers a correlated subquery's answer under the outer columns it names, in their own collation: by the address alone rené@ got the answer of rene@.
- Seen on MariaDB 10.11 with rené, rene, RENÉ, jose, josé (bookings by rené and jose): "booked" gave all five, "did not book" nobody, the MailChimp opt-outs named RENÉ although rené is opted in, periodic surveys took all five. MySQL 8.0 has no such cache and was right. Naming the id costs no time on 20,000 contacts.
- `subquery_cache` is never switched off on the server for this. SQLite cannot show the fault, so `tests/address_compared_exactly_test.php` refuses the shape in the source.

## When is it an IN with pg_email_address_exact_sql() instead?
- When the subquery holds another one that no index serves: `pg_audience_sql_did()` ("sent no form", "has bought: no"). A `NOT EXISTS` read that inner query again for every contact and did not end within 20 seconds on 100,000 contacts; `COALESCE(exact, '') NOT IN (SELECT exact …)` reads it once.

## What did a look-alike do before (#20410)?
- rené@… counted as rene@…: in or out of a contact group about bookings, "did not" rules and periodic surveys; its opt-in kept the other's opt-out from MailChimp; it was taken for a follower of a comment thread, a contact of a campaign's recipient, and for the sender already answered or held for the hour in a mailbox.
- A `DISTINCT` on an address folds the accent too and drops one of the two: `DISTINCT CAST(… AS BINARY)`, or none where PHP keeps each once.

## What refuses a new one?
- `tests/address_compared_exactly_test.php`: no product file puts two address columns together itself; migration steps are not read. A test that runs such a query in SQLite replaces `AS BINARY)` by `AS BLOB)`, as SQLite reads BINARY as a number type.
