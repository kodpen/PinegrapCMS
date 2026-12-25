---
name: address-columns-joined-exactly
description: A query that puts two address columns together (audience, campaign, comments, opted-out list) compares them exactly through pg_email_address_columns_sql()
---

## How does a query compare two address columns?
- Every join or subquery that puts two address columns together is written by one helper beside `pg_email_address_sql()`: letter case and the spelling of the domain do not count, an accent does. The plain comparison stays beside the exact one, so the index is used as before.
