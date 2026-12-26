---
name: http-failure-words
description: How a call to an outside address that got no answer is said (api_http_failure_text(), #21089): time-out, no connection, unknown name, certificate; where it is used and where curl's text stays
---

## What does a webhook without an answer say?
- `api_http_failure_text($outcome, $sends)` in `includes/api/outbound/http.php`, by curl's error number: late (28, with the seconds), no connection in time, name not found (6 and the check before the call), nothing takes calls there (7), certificate (60, 51, 77), no secure connection (35), broken off (52, 55, 56); curl's own English only for the rest.
- With `$sends` a late or broken answer adds that the call may have been received: a stand-in that answered after the limit had read the whole call. The flow box says "no answer from the webhook …"; "did not take it" is for an HTTP status.
- Where only the text was kept (`api_webhook_queue.last_error`), `api_http_failure_errno()` finds the number from curl's words.

## Where is it used?
- A flow's webhook and web address boxes (so also the run panel, Flow runs and the bell line) and the Webhooks list of Application Access.
- Not: the API's `last_error` and the Site Log line of a given-up delivery (curl's text), chat channels (`pg_curl_run()`), the certificate box, marketplaces, payment, labels.
- Tries and their times did not change.

Tests: `tests/http_failure_words_test.php`.
