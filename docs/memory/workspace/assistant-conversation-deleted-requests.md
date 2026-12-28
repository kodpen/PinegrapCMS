---
name: assistant-conversation-deleted-requests
description: Which proposals a deleted conversation takes with it, and why a lot with no request looks nothing up by the request's number: 0 is a real request_id
---

## Which proposals go with a deleted conversation?
- Those whose line goes (`message_id`), and those of a request that one of the lines asked or that one of them answers (`request_id`), where they were not applied.
- `request_id = 0` is a real value: a change of a job sent over the API, a page proposal made without a request. With no request in a lot, nothing is looked for by the request's number.

Related: docs/memory/workspace/assistant-conversation-deleted.md
