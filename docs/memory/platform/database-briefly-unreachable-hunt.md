---
name: database-briefly-unreachable-hunt
description: Bug hunt over a database away for a minute (stopped, full, lost mid-request): what visitors, services, the panel and jobs meet, what was fixed, what was left (#18172)
module: page_cache, mail_queue
---

## What did it fix?
- A connection lost while a page was being answered went out as 200 with the error text. A search engine could take it for the page and a payment or messaging service took it for "received". `pg_db_guard_lost_hook()` makes it 503, `Retry-After`, `no-store`, just before the headers leave; a redirect already decided stays.
- Lost in the first queries, the site said its config table is missing and offered the installer. `pg_db_guard_stop_if_lost()` gives the guard's answer instead (page, JSON or API shape): `init.php`, `router_output_error()`, `output_error()` of `get_file.php`.
- A database restarted while a payment service answered: the card was charged, nothing was recorded, and a renewal was charged again by the next run. `pg_payment_call()` now waits for the database after a success or an unclear answer.
- Same for the mail queue and the membership warning: the mail had left, the row was not marked, and it was sent again.
- Panel Save during the outage said "You are signed out". It says the site could not be reached (`heard()` in `pg_form_keeper.js`).
- The JSON answer's sentence was English in every panel; a browser set to Turkish gets Turkish.
- A scheduled task that lost the database half way ended with exit code 0; now 1 (`pg_db_guard_cli_watch()`).

## How does a script survive a lost connection?
- `pg_db_guard_wait_back($seconds)` after the slow outside call and before the write: 120 s in a job, 20 s for a visitor. It reopens the connection with its character set, sql_mode and time zone, and costs one `SELECT 1` when nothing happened.
- Table locks, named locks, transactions and temporary tables are gone after it: only for a write that stands alone.
- When the database stays away, a payment leaves driver, operation, state and transaction number in the error log.

## What read clean?
- Server stopped for a minute, or its connections full: 503 on pages, cart, files, robots.txt, `health.php`; back by itself within 3 s; no lock, no alert and no failed flag stays.
- A visitor's form: 503, and Back brings the page with what was typed; sending again works once.
- Workspace message, global search, bell, Page Design Studio save: the text stays, the failure is said, polling goes on.
- Webhooks cut at any query before the answer: 503, so the sender tries again. Driven unsigned or not set up only.
- SMS queue: a message cut while sending is marked uncertain and never sent again.

## What was left?
- `output_error()` in `includes/fn/core.php` still prints an HTML "Query failed" to `api.php`, the Site API and MCP (#18185).
- `email_campaign_job.php` can mail a recipient twice, the same fault as the mail queue's (#18184).

## Does the 503 page come back by itself?
- Yes, twice (#18365), after `Retry-After` plus 0–10 s at random; a hidden tab waits until it is shown. Then a "Try again" link stays.
- Only an HTML answer to a GET that a browser opened (`pg_db_guard_retries_itself()`): never a POST, `api.php`, the Site API, MCP, a job or a script's fetch.
- The tries are counted for each address in sessionStorage and lapse after ten minutes; when storage is refused there is no reload.
- No script is added under a Content-Security-Policy that cuts inline scripts (`pg_db_guard_policy_cuts_inline()`). The sentence is shown by the script itself, so a policy of the web server leaves the page without a false promise.
- The maintenance page does not do this.
