---
name: api-file-artifacts
description: Artifacts over the files API and MCP: the two filters of GET /files, the fields a file answers, the link that opens the Artifact Canvas, how both assistants find a person's artifacts
module: explorer_artifacts
---

## How does the API find what was made in the Artifact Canvas? (PR #21666)
- `GET /files` takes `artifact` (true, false) and `artifact_kind` (picture, animation, video, presentation). Both ask `includes/fn/explorer_artifacts.php`, the file the File Manager's Artifacts view reads, so the two never differ. An unknown kind is 422 `validation_failed` naming the four.
- `artifact=false` is the opposite condition; with an `artifact_kind` beside it nothing is found.
- `api_files_artifact_where()` (`includes/api/resources/files.php`) gives the conditions; the count (`include_count`) uses them too.

## What does a file answer?
- `artifact` (true or false), `artifact_kind` (null where it is none) and `canvas_url` (null where it is none), in every answer that holds a File: list, one file, upload, drawing.
- `canvas_url` is `view_folders.php?file=N&canvas=1`: it opens the file's folder and the canvas on it. The panel asks the sign-in and the edit right; the link gives none.
- A list reads the kinds of its page in one query (`api_files_present_rows()`, `pg_artifact_kinds_of()`), never `pg_artifacts_map()`, which reads every artifact of the site and is kept for the request.

## How is one kind filtered?
- `pg_artifacts_where_sql($column, $kind)` asks `pg_artifact_kind()` about each format and way of saving that stands on a marked version and puts the matching pairs in the condition: no second rule in SQL.

## How do the assistants find "the poster I made last week"?
- Claude: `files_list` with `artifact` and `sort` newest; its description says so in one sentence and asks for the name with `canvas_url`. The guide's Files line names it too.
- Pinegrap AI: `read_site` kind `artifacts`, `files.list` with `artifact=true`, newest first (the kind's `view` in `ws_ai_reads_catalogue()`); `status` is the kind, `search` a word. The tool group is called by poster, afiş, sunum, video and their like.
- A flow's assistant step reads it under the files area (`ws_assist_reading_rows()`).

## What is not told?
- An artifact in a folder that is not public is not listed, as no such file is ([[api-file-endpoints]]).
- Who made a file is not in the answer, so "I made" is found by word, kind and date, not by person.
- The rights are those of the files: `files:read`, which only an owner of the key with role 0 to 2 can give; a User's key and a User asking Pinegrap AI are refused.

## What are the figures?
- 100,206 files, 1,000 artifacts (PHP 8.6, MariaDB 10.11), the whole call: a page of 50 92 ms before, 89 after; 250 rows 90 and 91; with the count 118 and 116.
- `artifact=true` newest 99 ms, a kind 102, `artifact=false` with the count 141. With 20,000 artifacts and the count: 367 ms. No index is missing.

Tests: `tests/api_files_artifacts_test.php`, `explorer_artifacts_test.php`, `workspace_ai_reads_test.php`.

Related: docs/memory/ui/explorer-artifacts-list.md, docs/memory/workspace/workspace-ai-read-site.md
