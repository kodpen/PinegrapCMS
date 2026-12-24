---
name: exchange-rates-update
description: Update Exchange Rates (button and scheduled job) writes one Site Log line with the count, and a success notice only when a rate was written
module: currency_rates
---

## What does a run write?

- `update_exchange_rates.php` fetches every store currency plus `ERP_FX_CURRENCIES` (`pg_currency_rates_fetch()`), overwrites `currencies.exchange_rate` (a rate typed in Currencies too; Edit Currency says so) and stores one `currency_rates` row per fetched code (`erp/erp-money-and-currency.md`).
- The row's day is the day the feed published the rate: Frankfurter's `date` (the ECB reference day), through `pg_currency_rate_feed_day()`, never after today; HexaRate gives no day, so today. Until #13185 every row was dated the day of the run, so a morning or weekend run wrote the day before's rate as today's and each document took the previous business day's rate (`tests/currency_rates_feed_day_test.php`).
- A changed store rate notes the supplier feeds in that currency (`supplier-feed-several.md`), drops the kept pages and sends marketplace listings again; a rate typed by hand: `rate-jumps-overnight-hunt.md`.
- Callers: the Update Exchange Rates button on the Currencies screen (signed-in, token-checked) and the `update_exchange_rates` scheduled job (`pg_cron_is_background_run()`, user id 0).

## Which feed addresses are called?

- Frankfurter (ECB) in one batch call: `pg_currency_rates_frankfurter_url()` builds `https://api.frankfurter.dev/v1/latest?from=…&to=…`. The old `api.frankfurter.app` host answers 301 and the outbound client follows no redirect, so until #5924 every rate fell to HexaRate, one call per code (`tests/currency_rates_feed_url_test.php`).
- HexaRate (`hexarate.paikama.co`) per code for the rest. BGN is not in `pg_currency_rates_frankfurter_codes()`: the ECB stopped it when Bulgaria adopted the euro.
- A feed that moves again shows as the Frankfurter batch failing silently; check the address with `curl -I` before suspecting the parser.

## What happens when a feed is closed or answers something else?
- HexaRate is given up for the run after two calls in a row without an answer, or 40 seconds after the start (`PG_CURRENCY_RATES_SECONDS`); an answered refusal (404) counts for its own currency only. Before #18279 each currency waited 10 seconds, and a run the server stopped wrote nothing, not even the rates already read.
- Only a number above zero is a rate (`pg_currency_rate_number()`): an array, true or '1,234.5' was cast to 1 and stored.
- A rate far from the last one is refused (`rate-jumps-overnight-hunt.md`).
- A currency without a rate keeps its stored one and is reported as failed.
- A run no feed answered is due again in an hour (`pg_exchange_rates_retry_seconds()`), not the next day; each try writes its Site Log line. A run that got no answer or refused a rate does not count as finished (`pg_exchange_rates_run_done()`), so the bell's stopped-task alert comes after two days.

## What goes to the Site Log?

- One line per run, before the redirect, so the job logs too: `pg_exchange_rates_log_line($updated, $requested)` (`includes/fn/currency_rates.php`) gives the `pg_log_lang()` properties — "{var:1} of {var:2} exchange rates were updated", or "Exchange rates were not updated: no rate could be fetched ({var:1} requested)". Null (no line) when no currency besides the base was asked for.
- `log_activity()` names the signed-in user; the job logs with no user.
- Before #4273 the bulk change left no trace, while a single edit in `edit_currency.php` logs "Currency (…) was modified" (issue #4172).

## What does the screen show?

- The success notice "{var:1} exchange rates were updated" only when `$updated > 0`; otherwise only the errors: one when neither feed answered, and one per currency not fetched (commit 2c5da11c). Log line: PR #4273.

## Tests

- `tests/currency_rates_down_test.php`, `currency_rate_number_test.php`, `exchange_rates_retry_test.php` (closed feeds).
- `tests/exchange_rates_log_test.php` (log line), `tests/exchange_rates_indexnow_result_test.php` (notice).
