---
name: pinegrap-ai-claude-parity-steps-4
description: Steps PP13-PP14 of plans/pinegrap-ai-claude-parity.md: Pinegrap AI finds where a site keeps its posts, reads the earlier ones and drafts a post there; article pages and the document card
---

## What is asked?
- Owner (2026-12-21, `workflow/decisions-made-product-271.md`): asked for a blog article, Pinegrap AI wrote a document and could not put it on the site. It must find how the site keeps its posts, read the earlier posts and write the new one the same way.
- Claude does it over MCP today: the `blog_post` prompt's road (`api/mcp-form-guidance.md`, `api/api-form-submission-writes.md`). These steps give Pinegrap AI the same road as tools.

## What does PP13 change?
- `find_post_homes` (`ai_posts.php`): where the site keeps posts, within the asker's rights. A site of the older kind: the forms whose records a form list and a form item page show. A site made in the Page Design Studio: the blog form (`pg_blog_form_page_id()`), every collection with a record page, a plain form with a record page. Each home: its name, kind, fields, and whether it holds a status and a date.
- `read_posts` (home, at most 5): the newest live posts with every field's value: the body's headings and length, the cover, the categories, the language. The model writes the new post in that shape.
- `draft_post` (home, values): through `pg_submitted_form_create_check()` and `pg_submitted_form_create()`, never live: saved for later, or the status option that does not publish. Pictures as the API takes them. The HTML is cleaned as the API's write cleans it, and what was removed is told.
- Card under the answer: "Draft · Post: <title>", the home's name, "Open" (the record on its page, or its panel screen where it has no page). Publishing is the person's on that screen; `publish_post` asks every time through the leave card.
- Two homes or more: the assistant names them and asks which. None: it says so and where a blog is made; it makes none.
- Tests: the homes of a site of each kind, the shape read, a draft that is never live, the refusals. About 900 lines; no schema. After PP1.

## What does PP14 change?
- Article pages: a site that keeps each article as a page of its own (pages under one folder with a shared layout) is a home of kind page; a draft goes through the new page tool the assistant box has (`propose_page`, `workspace/workspace-flows-assist-page-new.md`), always a draft.
- The document card of an answer (Save as a note, Send to channel, Download as PDF) gains "Save as a draft post" where the reader has one home, a menu of homes where more: the same writer as `draft_post`.
- About 600 lines; no schema. After PP13.

## What do they leave out?
- Making a blog or a collection, a post's translation, scheduling a post: later steps, each with its own entry.
