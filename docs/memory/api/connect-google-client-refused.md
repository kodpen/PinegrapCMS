---
name: connect-google-client-refused
description: Google's invalid_client / unauthorized_client read as the place on Connections › Google to correct the application: the helper, the connect message, the screen (#14788)
module: google_cloud
---

## What does the person see when Google refuses the application?
- The sentence "Google refused the application's client ID or client secret. Correct them on Connections › Google › <application>." instead of Google's raw "invalid_client: The provided client secret is invalid." (#14752, fixed by #14788).
- <application> is the part `pg_connect_app('google')` used: "Sign in with Google application" (`#connections-signin`) when connecting fell back to it (`source` `signin`), else "Connected accounts application" (`#connections-details`), both on `connections.php?service=google`.

## Which function reads it?
- `pg_google_cloud_client_refused($text, $source, $code)` (`includes/fn/google_cloud.php`, pure): `invalid_client` or `unauthorized_client` as the code given (it wins over the text) or as a word in the text (`invalid_client_metadata` is not one). Answers text, place, url, or null.
- Only Google's errors are read so: the sentence names Google's page.

## Where is it shown?
- Connecting (`pg_connect_finish()`): both failures, the redirect's `error` and the token request's `error_code`, go through `pg_connect_refused_text()`: "Google did not connect the account: <sentence> Details: <Google's words>". The message is a flash every screen prints escaped (Search Console, Mailboxes, Connections), so it names the place in words, with no link.
- Connections screen: `connections_error_html($text, $provider_key)` for a Google account (an account's last error, a service page's last error, Check's answer) shows the sentence, a "Correct them" link to the part and Google's text under Details, like the disabled-API answer (`ui/connections-provider-page.md`).
- The account's and application's amber pills for the same error: `api-connected-accounts-renewal.md`.

## What does it not change?
- Nothing stored: the row stays `active` with its `last_error`; a corrected secret clears it at the next renewal or Check.

Tests: `tests/google_cloud_test.php` (`test_google_cloud_client_refused_names_the_place`), `tests/connect_test.php` (`test_connect_refused_text_names_the_place`).
