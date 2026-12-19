---
name: mailchimp-settings-hunt
description: Bug hunt of Mailchimp's page on Connections (December 2026): pasted key cleaned, list and store ids one path segment, an unreachable Mailchimp not called a wrong key; what read clean, what was left
module: mailchimp_settings
---

## What did the hunt fix?
- A pasted key with a zero-width space, a byte-order mark, a no-break space or a line break: one before the key passed the data-centre check and went inside the Basic auth value (401, "not valid"); one after it refused the key. `pg_mailchimp_settings_clean_id()` drops them; a key loses every space, a list or store id only those at its ends.
- List ID and Store ID went into the request path as typed: "../ping" as the List ID asked `/ping`, which answers, so the list was accepted and saved. With the sync on, `pg_mailchimp_settings_id_ok()` takes letters, digits, `.`, `_`, `-`, `:` (a host with its port), at most 100; else "{var:1} may hold only letters, digits, dots, dashes, underscores and colons." The ids are also `rawurlencode()`d in the check's paths.
- A timeout, 429, 5xx or a body that is not JSON was marked "Sorry, the API key is not valid" (or List ID / Store ID) on a good account. `pg_mailchimp_settings_refused()` reads only a 4xx problem body other than 429 as a refusal; anything else says "Mailchimp could not be reached. Nothing was saved; try again in a few minutes." Nothing is written in either case.

## How are the Mailchimp questions tested?
- `pg_mailchimp_settings_ask($decision, $request, $site)` holds them and returns the marks; `pg_mailchimp_settings_check()` passes `mailchimp_request` and the site's name, e-mail and currency. Tests pass a stub (`tests/mailchimp_settings_hunt_test.php`).

## What read clean?
- The key is never drawn back (value, attribute, refusal sentence: the reason is masked and escaped). A data centre that is not a plain label (`-us12.evil.test`, `-us12/`, `-US12`, `-us12:443`) is refused before any request.
- An empty key box keeps the stored key; the tick clears it; a typed key wins over the tick. A new key with the old list: the list or store check refuses it.
- A refusal writes nothing: `connections.php` saves only without form errors.
- A missing store is created once with the site's name and the list typed; a second save finds it and posts nothing; a store of another list is refused with nothing written at Mailchimp.
- Historical Sync and Limit Sync: negative, decimal, text, `1e3`, past 65535 / 4294967295 are refused; blank is no bound.
- Disconnect clears `mailchimp` and `mailchimp_key` only; the running claim is the job's (`mailchimp-sync-running-claim.md`); a run already started keeps the key it read.
- Every value in the fields is escaped, every text goes through `lang()`.

## What was left?
- With the sync off a save asks nothing: a key, list or store typed then is stored unchecked and is checked when the sync is switched on.
- A 2xx answer that is not JSON for the list or store passes the check.

Tests: `tests/mailchimp_settings_hunt_test.php`. Page: `ui/connections-mailchimp-page.md`; key: `core/mailchimp-key-kept.md`.
