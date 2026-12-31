---
name: workspace-flows-assist-outside-record
description: The job record's line of an outside read: "Source read", "Outside its permission", "Source not read" with its reason (#14512); a web search is "Searched the web", no source
---

## How is an outside read drawn?
- Log kind `source_read` {source, name, bytes, cut} or {source, name, refused} (written by `includes/workspace/assist_outside.php`), drawn by `ws_assist_record_source_read()` in `includes/workspace/assist_record.php`, tile `bi-link-45deg`.
- A read: "Source read · <address or server · tool> · 2.1 KB · untrusted data" ("the rest did not fit" when cut).

## How is a web search told from a source?
- A search of Pinegrap AI (`search_web`) is kept with the same kind and source `search`, its name the words. `ws_assist_record_is_search()` tells it: "Searched the web · <words>", or "The web was not searched · <words>" (the log keeps no reason), tile `bi-globe`; the row's `kind`, in the API's `log` too, is `web_searched`. Before, it read "Source read" with the words as if they were a source.
- What counts opened sources asks for source `web` (`ws_link_preview_opened()`); a new count of `source_read` lines leaves `search` out.

## Is what a research read the same line?
- No: its searches and pages have the kind `pass_read` and count as no source the writer opened (`site-keeper-research-record.md`).

## When is it "Outside its permission"?
- Only for a read the job's permission did not allow: `not_listed`, `redirect_out`, `private`, `port`. Line: "Outside its permission · wanted to read <name> · not done".

## What is a read that failed for another reason?
- "Source not read · <name> · <reason>": `status` answered with an error, `failed` could not be reached, `type` not text, `redirect_bad` redirects too many times or to nowhere, `later` the service answers later.
- An unknown reason is "Source not read · <name>", never "Outside its permission".

## Why?
- Until PR #14526 every non-empty `refused` drew "Outside its permission", also a listed address that answered 404 or an MCP service that failed or would answer later: the user read it as the job stepping outside its permission (#14512).
- Test: `test_workspace_flow_assist_record_source_not_read_reason` in `tests/workspace_flow_assist_record_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-outside.md, docs/memory/workspace/workspace-flows-assist-record.md
