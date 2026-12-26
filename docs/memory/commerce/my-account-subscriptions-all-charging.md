---
name: my-account-subscriptions-all-charging
description: My Account lists every subscription that can still charge the customer, first and uncut; the 50 counts the cancelled and ended ones alone; where the states come from, and the reads in one set
module: subscriptions_account
---

## Which subscriptions does My Account list?
- Every one that can still charge the customer, first, newest first: running (also one that starts later), past due, paused, held for a payment's outcome. None is cut, however many there are.
- Then the newest 50 (`PG_SUBSCRIPTION_CUSTOMER_LIMIT`) of the others, cancelled and ended. A cancelled one is charged no more, also while it runs until its paid day.
- Before, the list was the newest 50 whatever their state: one that still charged and stood behind 50 newer ones could not be paused or cancelled there.

## Where do the states come from?
- `pg_subscription_renewal_charging_statuses()` (`includes/fn/subscription_renewal.php`) asks `pg_subscription_renewal_is_due()`, the function that decides a renewal, for each stored status, and adds those `pg_subscription_transition_allowed()` lets move back to one. No list of its own: a status added later is asked too.

## What does the sentence say?
- "Every subscription that can still charge you is listed. Of the cancelled and ended ones, the newest 50 of 60 are shown; for an older one, please contact us." Nothing while all are listed. `pg_subscription_customer_over_count()` counts the cancelled and ended rows alone, and asks the database only when 50 of them are listed.
- The value `__subscriptions_note` and the flag `has_more_subscriptions` are the same as before (`my-account-lists-newest.md`), so a saved page needs no change.

## How is the list read?
- In one set, whatever its length: `pg_subscription_customer_rows()` asks four queries (one more when a VAT id is the reason of a price change), the last events by `pg_subscription_last_events()`; the addresses by `pg_subscription_rows_addresses()`, as the panel and the Site API. Before, each row asked up to six of its own.
- A new fact of a row is read for all rows together, or a company's page asks a query a seat: `tests/subscriptions_customer_rows_test.php` compares the queries of 3 and of 1,000 running rows.

## How fast is it with 1,000 running subscriptions?
- Sandbox, MariaDB, PHP 8.3 without OPcache, one customer with 1,000 running and 60 over, the request's time: closed section 0.4 to 0.5 s, 156 queries (one row: 0.2 s, 154); the list opened into elements 0.6 s; 2,000 running 0.6 s. HTML 2.3 MB, 7 MB of memory. The old reading with the limit raised: 1.0 s, 5,969 queries. (confirmed 1, 2026-12-25)
- In Chromium on the same machine the page is loaded after 1.1 to 1.2 s, one of a single row after 0.45 s: the rest is the browser's own work on 1,050 rows of forms.
- So it has no pages. Architect (2026-12-25): a list that takes over a second is paged, never cut.

## What about the other lists?
- `GET /customers/{id}/subscriptions` pages by a cursor and cuts nothing: 1,060 rows in 22 pages. The Storefront API lists no subscriptions; an address names every running one delivered to it. The classic My Account page shows none.
- A list of `account.subscriptions` with a limit set in the editor is still cut to it, those that can still charge first: the limit is the site's own choice.

Test: `tests/subscriptions_customer_rows_test.php`.

Related: docs/memory/commerce/my-account-lists-newest.md, docs/memory/commerce/subscriptions-account.md, docs/memory/commerce/subscriptions-address-my-account.md
