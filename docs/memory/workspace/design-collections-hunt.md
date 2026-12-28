---
name: design-collections-hunt
description: Every ready design's collections tried for an assistant (create, publish, seen by a visitor): what was found, reference fields by code or name, starting values of draft_post, what was read clean
---

## What was tried?
- All 57 design templates installed on one sandbox, 225 collections. In each a record was made as a job makes one (`record_new`), completed, and looked for as a visitor on every public list and on its own page; then a draft as `draft_post` writes one.
- Seen on a list: every one completed. The 119 record pages opened, each with its record.
- Not on a home page: a record not marked "featured", an event later than the next three. That is the design's choice, not a fault; the list page has it.

## Which list never came to a new record?
- The starter design's About page (`about_team`): the 12 oldest people of the staff form, and no other public list, so the thirteenth was never seen. It is no longer cut; the widget pages a list by itself (2.8.11, installed designs unchanged).
- `test_design_template_collections_reach_every_record` asks of every design that each public collection has a list that is not cut.

## Which fields stopped a record?
- A required field that names a record of another collection: a work's artist (Art Gallery), an episode's podcast (Podcast Network), a performance's production (Theatre). The record was saved and could never be published.
- The required box of News, Magazine and Social Community ("I wrote this myself"): not here, a person's statement.

## How does an assistant fill a field that names a record?
- `includes/workspace/answer_references.php`: a field of kind reference, product or page with one answer (text box, radio buttons, pick list) is filled in a new record of a job by the record's reference code (a product's or a page's number), or by its name when one record has it.
- Left out while required, or unknown: the refusal lists up to 25 as `code (name)`. Nothing to choose yet: the field stays closed and the record is saved without it.
- `find_post_homes` gives such a field `takes` and `choices` (code => name); `draft_post` takes the code.
- A card and the drawer show the record's name, not its code (`ws_answer_references_named()`).
- Several answers in one field (check boxes, a pick list of several) are filled on the record's screen.
- A change proposed before such a field could be filled is written as it was approved, without it.

## Why did a drafted post miss a starting value?
- `draft_post`, the document card and the flow box "Write a post" left a field nobody answered empty, while "New post" gives it its default value or marked option: a library item was not among the new arrivals, a work had no availability.
- `ws_ai_posts_draft_input()` gives them now. Not for a field held to a format (date, time, number, e-mail): its default is written the site's way, which the API refuses. The API itself and Claude's `forms.submission_create` still store what they are sent.

Tests: `tests/workspace_answer_references_test.php`, `tests/workspace_ai_posts_test.php`. Related: [[workspace-flows-assist-record-new]], [[workspace-ai-post-tools]], docs/memory/designer/collection-fields.md
