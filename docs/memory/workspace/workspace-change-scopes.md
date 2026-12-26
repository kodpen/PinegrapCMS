---
name: workspace-change-scopes
description: With which scope an application (key or connection) is given the name of a record in a proposed change: ws_change_named_kinds(), own kind hidden, others by kind and number, decision and undo
---

## When is a record named to an application?
- A record named in a proposed change is named to an application only with the scope that reads that record; without it, by kind and number ("Contact #12"). The proposal is taken either way: a missing scope of a named record never refuses it.
- `ws_change_named_kinds()` (`includes/workspace/change_scopes.php`) is the one list: kind => scope, word. A tag's scope is `ws_ai_type_scope()`'s; a user account is users:read. A kind in no list is named to no application.
- The words without the scope are the same whether the record is there, gone or closed to the person.

## And the record the change is made on?
- Its scope (`ws_change_own_scope()`) refuses a proposal, as `ws_proposal_scopes()` asks; a kind with `propose` in its entry is proposed with that scope instead (a comment: read with comments:read, proposed with workspace:read, since a person decides it). A change read later without it (the scope taken away, another's proposal) has `hidden` true: kind, number and tag, no name, value or reason.

## Which answers ask the list?
- `ws_api_changes_present()`: the proposal's answer, GET /workspace/changes, my-day and the answers of apply, dismiss and undo. Values one by one (`ws_change_scoped_field()`), the tags of the reason, a bulk change's summary (`ws_bulk_summary_unnamed()`), the form or contact group a flow's start waits for, and the error, which may name a record.
- The locked decision of a change and of its undo, in GET /workspace/decisions and in a message (`ws_change_scoped_message()`): where a scope is missing, it is written again from the change with the changed fields and no value.
- MCP tools run the same routes (confirmed 1, 2026-12-25). A new answer that names a change's record goes through these functions.
- Every other text an application is given (a tag, a decision of the record drawer or a scheduled action, a search): `workspace-app-record-names.md`.

## Who is not an application?
- `ws_change_reader_scopes()` is null for a person: the panel, their own team device, their own assistant in their talk. What a person reads is `workspace-change-readers.md` and `workspace-change-names.md`.

## What does a new kind or field need?
- A field that points at a record goes into `ws_change_named_fields()` (a list of ids says its kind itself, and `ws_change_points_to()` is read too), its kind into `ws_change_named_kinds()`. A number or list that names no record goes into the test's list.
- `tests/workspace_change_scopes_test.php` walks every kind and field of a site with every module (`tests/helpers/change_kinds_all.php`) and fails for one in no list.

Related: workspace-app-record-names.md, workspace-change-proposals.md, workspace-record-kinds.md, workspace-api-changes-reach.md
