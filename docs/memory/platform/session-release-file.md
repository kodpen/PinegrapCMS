---
name: session-release-file
description: Which pages load includes/fn/session_release.php themselves (address suggestions at checkout, Map of places search, place coordinates, Site Settings), and the test that runs them (#20972)
module: session_release
---

## Who loads includes/fn/session_release.php?
- Neither `init.php` nor `functions.php`: each request that lets the session go loads it with `require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');` after `init.php`.
- `address_suggest.php` (address suggestions of every address form), `places.php` (the typed address of the "Map of places" block), `place_coordinates.php` ("Find from the address", "Find missing coordinates"), `settings_pane.php` (Site Settings), `translations_action.php` (a running translation, its CSV import: `translation-run-session-release.md`) and `includes/fn/list_import_run.php` (list imports).
- `includes/fn/address_autocomplete.php` calls none of its functions: `pg_addr_session_settle()` writes the suggestion store back by itself, as the list asked for last must stay.
- A new page that calls `pg_session_release()` or `pg_session_settle()` adds the same line.

## What went wrong without it (#20972)?
- From #18279 the three address and map pages called `pg_session_release()` without loading its file: "Call to undefined function", answered as HTTP 500. No suggestion list opened at checkout, Find on the map found nothing and both coordinates buttons failed.
- The test of that change looked for the call in the text of the pages, so it stayed green.

## What guards it?
- `tests/address_service_session_test.php` runs each page in a PHP process of its own with a faked `init.php` that loads what the page is given in place of the database, a faked provider answer and a real file session. It checks the status and the JSON, that the lock is free while the provider is asked, and what the stored session holds afterwards: this request's own writes and another request's.
- A provider that does not answer: status 200, `{"ok": false, "suggestions": []}`.

## Which panel requests must let the session go?
- Each one that calls an outside service: the rule and the pages are in `outside-call-session-release.md`.

Related: docs/memory/platform/settings-pane-session-release.md, docs/memory/platform/session-lock-light-requests.md, docs/memory/commerce/address-autocomplete-hunt.md, docs/memory/platform/place-coordinates.md
