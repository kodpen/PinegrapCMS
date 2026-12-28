---
name: design-collections-hunt
description: Every ready design's collections tried for an assistant (create, publish, seen by a visitor): what was found, starting values of draft_post, what was read clean
---

## What was tried?
- All 57 design templates installed on one sandbox, 225 collections. In each a record was made as a job makes one (`record_new`), completed, and looked for as a visitor on every public list and on its own page; then a draft as `draft_post` writes one.
- Seen on a list: every one completed. The 119 record pages opened, each with its record.
- Not on a home page: a record not marked "featured", an event later than the next three. That is the design's choice, not a fault; the list page has it.

## Which list never came to a new record?
- The starter design's About page (`about_team`): the 12 oldest people of the staff form, and no other public list, so the thirteenth was never seen. It is no longer cut; the widget pages a list by itself (2.8.11, installed designs unchanged).
- `test_design_template_collections_reach_every_record` asks of every design that each public collection has a list that is not cut.

## Which fields stopped a record?
- A required field that names a record of another collection: a work's artist (Art Gallery), an episode's podcast (Podcast Network), a performance's production (Theatre). A job's new record was saved without it and could not be published until a person filled it.
- The required box of News, Magazine and Social Community ("I wrote this myself"): not here, a person's statement.

## Why did a drafted post miss a starting value?
- `draft_post`, the document card and the flow box "Write a post" left a field nobody answered empty, while "New post" gives it its default value or marked option: a library item was not among the new arrivals, a work had no availability.
- `ws_ai_posts_draft_input()` gives them now. Not for a field held to a format (date, time, number, e-mail): its default is written the site's way, which the API refuses. The API itself and Claude's `forms.submission_create` still store what they are sent.

Tests: `tests/design_template_collections_test.php`, `tests/workspace_ai_posts_test.php`. Related: [[workspace-flows-assist-record-new]], [[workspace-ai-post-tools]], docs/memory/designer/collection-fields.md
