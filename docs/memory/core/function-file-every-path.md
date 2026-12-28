---
name: function-file-every-path
description: A function's file is loaded on every path that calls it: where the load stands, what a load in a branch does to the other branch, and the faults mended on 2026-12-26 with who met them
---

## Where does the load of a function's file stand?
- `require_once` stands in the branch that calls, before the call, or above that branch. A load in another `if` or in a loop leaves the path beside it with an undefined function: an error page.
- A second `require_once` of the same file further down costs nothing. Add it rather than reason that the first branch ran.
- A list that may be empty, a total that may be 0 and a loop that may not run are the usual ways past a load.
- The test reads every file strictly and says what it follows: `function-file-reader.md`.

## What was at fault in includes/fn/ (#21557)?
- Cart (express order) and order preview, classic look: an applied gift card with a total of 0 gave an error page (`credit_in_totals.php`).
- Classic search results with Advanced search and no catalogue search: 100 results or more gave an error page (`classic_catalog.php`).
- A flow's Try on an e-mail to a contact group (`email_campaign_send.php`), and a list of products typed in the Workspace with a price like `99 TL` (`product_builder.php`), stopped with an error.
- A submission set back to incomplete through a proposed change stopped after its writes (`form_finish.php` in `ws_change_write_form()`).
- Connections, Google reviews: every try answered "The address cannot be checked here", as `pg_curl_run()` refuses `check_address` while `includes/api/outbound/http.php` is not loaded.

## What was at fault outside it (#21698)?
Each was seen on the code before, in a process with what its entry point loads.
- Marketplace job: a product's own attribute that takes one of a list of values had no `mp_match_text_pick()` (`outbound/matching.php`).
- Any question to Pinegrap AI with the quota used up, while another request had an answer half written: the closing of that request stopped (`ws_run_lock_kept()`, `run_lock.php`).
- The scheduled job of the Workspace: a job handed to Claude or an MCP agent stopped before its call (`ws_assist_job_token()`, `api_assist_jobs.php`).
- The same job carrying on a request that waits for the Studio's Console did not see the wait: a `function_exists()` hid the missing file (`ws_ai_step()`).
- Panel: a flow started in the request that applied an assistant's task card stopped (`ws_api_app_id()` asked for the API's sign-in).
- API: the look of a 3D draft on a site with the Workspace off (`ws_ai_vision()`, `ai_images.php`).

- Studio, with the Workspace switched off while a tab waits for its assistant's answer: the status call stopped (`pg_design_ai_tab_records()`, `ws_channel_is_assistant_talk()`). A question that answers "nobody" when a module is off says nothing about its file: the next line still calls it.

The other loads added there stood on a branch beside the call or behind an answer the reading cannot follow; they were not walked one by one.

Related: docs/memory/core/functions-manifest-load.md, docs/memory/core/function-file-reader.md
