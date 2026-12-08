---
name: workspace-flows-assist-outside-record
description: The job record's line of an outside read: "Source read", "Outside its permission" only for a read the job may not make, "Source not read" with its reason for the rest (#14512)
---

## How is an outside read drawn?
- Log kind `source_read` {source, name, bytes, cut} or {source, name, refused} (written by `includes/workspace/assist_outside.php`), drawn by `ws_assist_record_source_read()` in `includes/workspace/assist_record.php`, tile `bi-link-45deg`.
- A read: "Source read · <address or server · tool> · 2.1 KB · untrusted data" ("the rest did not fit" when cut).

## When is it "Outside its permission"?
- Only for a read the job's permission did not allow: `not_listed`, `redirect_out`, `private`, `port`. Line: "Outside its permission · wanted to read <name> · not done".

## What is a read that failed for another reason?
- "Source not read · <name> · <reason>": `status` answered with an error, `failed` could not be reached, `type` not text, `redirect_bad` redirects too many times or to nowhere, `later` the service answers later.
- An unknown reason is "Source not read · <name>", never "Outside its permission".

## Why?
- Until PR #14519 every non-empty `refused` drew "Outside its permission", also a listed address that answered 404 or an MCP service that failed or would answer later: the user read it as the job stepping outside its permission (#14512).
- Test: `test_workspace_flow_assist_record_source_not_read_reason` in `tests/workspace_flow_assist_record_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-outside.md, docs/memory/workspace/workspace-flows-assist-record.md
