---
name: assistant-post-change
description: How Pinegrap AI changes a stored blog post (#21849): the tag and kind of change on each post read, who is offered it, tags on read_site and read_module rows, why a read row counts as seen
---

## How does an assistant change an existing blog post?
- With `propose_change`, as any record: a post kept in a form is kind `form` (action `update` or `delete`, `answers` by the home's field names, only the ones that change), an article page is kind `page`. There is no tool of its own for it.
- `read_posts` and `draft_post` say so in their answer (`to_change`, `ws_ai_rt_posts_told()`), not in the tool list or the system text, which have no room.
- A body is told as its shape: the assistant reads the whole text with `read_record` first and sends it back whole. A text the tool answer cut (`...[cut]`, 12,000 characters) must not be sent back.
- A draft or an older post that `read_posts` does not list is found with `search_records`, type `form`, by its title.

## What does each post read carry?
- `kind`, `tag` (`<#form:ID>` or `<#page:ID>`) and `change`, the type `propose_change` takes (`ws_ai_rt_posts()` in `includes/workspace/ai_record_tags.php`). Live posts, drafts and the post just drafted alike; Claude's drafts route too.
- `change` stands only where the asker may change the record (`ws_change_allowed()`); with none in the answer, `to_change` says the posts are not theirs to change. The card's own check stays the guard.

## Why was a right change refused, and a post tagged as a message? (PR #21857)
- A post had a bare `id`: the model made up `<#message:802>`. And a read did not note the post as seen, so `propose_change` answered "Do not guess ids".

## Do the other reads tag their rows?
- `read_site` and `read_module`: every kind with a tag of its own has `tag` first on each row (`ws_ai_rt_types()`; a form is tagged as its page, a submission as `form`). A list of a kind with no tag starts with `tag_note`: name them in words.
- A new kind of either read whose record has a tag goes into `ws_ai_rt_types()`.
- The tag is added before the answer is measured, so a long list still fits (`ws_ai_rt_run()`).

## Which rows may then be changed?
- Those a tool read: `ws_ai_rt_seen()` notes the rows' own `tag` alone. A tag written inside a visitor's words is not noted.

## What does a made-up message tag show?
- To a person who may not read that message: its number and "You cannot see this message.", no text, sender or channel (tried on a sandbox, 2026-12-27).

Tests: `tests/workspace_ai_record_tags_test.php`. Related: [[workspace-ai-post-tools]], [[workspace-change-choices]]
