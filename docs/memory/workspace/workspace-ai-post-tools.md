---
name: workspace-ai-post-tools
description: Pinegrap AI's post tools find_post_homes, read_posts and draft_post (ai_posts.php): what a home is, the shape a post is read in, a draft never live, the card "Draft · Post", Claude's routes
---

## What do the tools do?
- `find_post_homes`: where the site keeps posts, within the asker's rights. `read_posts` (home, 1-5): the newest live posts. `draft_post` (home, values): a new post there as a draft. All in `includes/workspace/ai_posts.php`, PP13 of `plans/pinegrap-ai-claude-parity-steps-4.md`.
- Offered to a request a person asked, not to an MCP server's alias, a flow's assistant job or the Studio's page request; group `post` of `ws_ai_tool_groups()` (blog, makale, gönderi, haber, post, article, news, collection).

## What is a home?
- The site's blog form (`pg_blog_form_page_id()`), even before a page shows it; else a form whose records a public page shows: a designed record view (`pg_ap_record_page()`, page `studio`) or a classic form item view page (`api_form_classic_record_page()`, page `classic`). Kind: blog, collection (`custom_form_pages.collection`) or form; a folder of article pages: page (`workspace-ai-post-pages.md`).
- Each: id, name, kind, page, live posts counted, fields (name, label, type, role, rich_text, required, option values), `has_status` (a field with role status) and `has_date` (a date or date and time field). At most 12, the blog first.
- None: it says so and where a blog is made. Two or more: it asks which, unless the request names one.

## How is a post read?
- `forms.submissions` (complete, newest, 30) run in this request; only `visible` records, at most 5. A rich text value is its shape, never its text: headings, characters, words, paragraphs, pictures, links, lists, the first 200 characters. A picture is its address; another value is cut at 300 characters; a choice repeated is a list.

## How is a draft written, and why is it never live?
- Through `forms.submission_create`, the route Claude uses: `pg_submitted_form_create_check()` / `pg_submitted_form_create()`, the rich text cleaned as the API cleans it, `removed` told back to the model. No second write path.
- Always `complete` false (saved for later), and a Status field holds its first option whose `publishes` is false, whatever the model sent. Both, since a complete record with a draft status could still show in a list that does not filter on status.
- Values: field name => text, HTML, a list of option values, or a file id for an upload field (pictures already on the site; Pinegrap AI uploads none).
- Publishing is the person's, on the record's screen. No `publish_post` tool exists; one added later is a change kind that asks every time (`decisions-made-product-234.md`).

## Which permissions does it need?
- Pinegrap AI's key with `forms:read` (find, read) or `forms:write` (draft); without it the model is told to ask the person to grant it on the app's row in Site Settings > Assistants and agents. Then the key narrowed to the asker (`ws_report_ai_scopes()`), and the API's folder rule (`api_form_owner_filter()`) with the asker as owner.
- The route runs with `api_current_app()` set to Pinegrap AI's key owned by the asker, and `sessionusername` for the log, all restored after (`ws_ai_posts_route_run()`).

## What does the person see?
- In a talk, a card under the answer: "Draft · Post: <title>", Where: the home, the line "Saved as a draft. It is published only from its own screen." and "Open the post" (`preview_url`: `view_submitted_form.php`; a draft has no live page).
- Document card's draft post: `workspace-ai-post-document-card.md`.
- Drawn by the proposal card of `pg_assistant_cards.js` as a decided card (status applied, `flow_url` the link); `ws_talk_extras()` adds it from the work file's `posts`.

## Does Claude have the same road?
- Yes, over MCP: `forms.list`, `forms.get`, `forms.submissions`, `forms.submission_create` and the `blog_post` prompt (`api/mcp-form-guidance.md`). The three tools stand in the `forms` family of `ws_ai_parity()`.

Tests: `tests/workspace_ai_posts_test.php`.
