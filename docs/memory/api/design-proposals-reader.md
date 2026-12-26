---
name: design-proposals-reader
description: Who reads a page proposal over the Site API and MCP (design.proposals.list, .get, .apply, pending_proposals): the application that made it and who may read where it was left
---

## Who reads a proposal?
- The application that made it, and who may read where it was left. The gate is the Studio's, `pg_design_ai_proposal_open()` (`includes/fn/designer_ai_calls.php`, `designer/studio-assistant-calls.md`); the API has no rule of its own.
- It is asked with `api_design_reader()`: the key owner's id and role and the application's `app_id`.
- A team devices session or an OAuth connection is asked as its person alone (`app_id` 0): one `api_apps` row stands for everybody signed in through it.
- A change left in a channel the owner does not read is given without the request's words: `summary` '' and `message_id` null (`pg_design_ai_words_open()`).

## What is answered for any other?
- `GET /design/proposals/{id}` and `POST /design/proposals/{id}/apply`: 404 `not_found`, the answer of an id that is not there (`api_design_proposal_or_fail()`). `apply` keeps 409 `proposal_not_yours` for one the caller reads and did not make.
- `GET /design/pages/{id}/proposals` leaves it out. The 50 are counted after the gate: older rows are looked at, 200 at a time, until they are full.
- `pending_proposals` of a page counts the same ones (`api_design_pages_pending()`), so the number and the list agree.
- MCP runs the same handlers.

## What trips here?
- `designer_ai_calls.php` is loaded at the top of `resources/design.php`: PHP looks a function up before it runs its arguments, so a loader inside `api_design_reader()` comes too late for `gate(api_design_reader(), …)`.

## Where are the tests?
- `tests/api_design_proposals_reader_test.php`: two applications, an owner outside and inside a private channel, a session, the limit, the Workspace's buttons.

Related: docs/memory/api/design-proposal-apply.md, docs/memory/designer/studio-assistant-calls.md, docs/memory/api/api-device-sessions.md
