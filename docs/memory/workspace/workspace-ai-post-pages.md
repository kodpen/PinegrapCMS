---
name: workspace-ai-post-pages
description: Article pages as a home of posts (kind page): a folder of pages of one design, each a long body; read as posts, drafted as a new page change copying the newest article, never published
---

## What is a home of kind page?
- A site of the Page Design Studio that keeps each article as a page of its own: a folder (not the top folder, the Drafts or the Recycle Bin) whose newest pages (12 read) hold at least 3 articles made with one design, and those are at least half the pages read. PP14 (second part) of `plans/pinegrap-ai-claude-parity-steps-4.md`.
- `page.page_home` holds yes, no or empty: the three queries ask `<> 'yes'`. Until PR #18816 they asked `= '0'`, which no page answers, so no site was ever shown a folder of article pages.
- An article is a page whose longest text place is a block of markup (a paragraph, a heading from h2, a list or a quote) of at least 600 characters of text (`ws_ai_post_pages_body_key()`). The rule is pure: `ws_ai_post_pages_home_of()`.
- Its id is the folder's id made negative (`ws_ai_post_pages_home_id()`), so it never meets a form's page id. Its name is the folder's; posts counts the folder's live pages of that design.
- Fields as find_post_homes gives them: title (role title), body (rich text), description (the meta description).

## Who sees it?
- The reader may make the new page change (`ws_change_allowed()` of `page_new`: a full designer) and edit the folder; Pinegrap AI's key holds `pages:read` (find, read) or `pages:write` (draft), narrowed to the reader as for forms (`ws_ai_posts_all_homes()`).
- It stands in find_post_homes after the form homes (12 at most together), and in the document card's "Save as a draft post" menu beside them (`ws_ai_posts_card_homes()`).

## How is it read?
- read_posts gives the newest article pages as posts: title, the body place's shape (`ws_ai_posts_body_shape()`), the address, the time (`ws_ai_post_pages_read()`), its page tag and how it is changed (`assistant-post-change.md`). Newest is by the last save; the answer says a page keeps no date of publishing.

## How is a draft written?
- `ws_ai_post_pages_write()`: `ws_change_check()` then `ws_change_write()` of `page_new`, the writer of the assistant box's propose_page (`workspace-flows-assist-page-new.md`): a copy of the folder's newest article, in that folder, made as a draft; `publish` is never set. Only a flow's "Write a post" box with its switch on then runs `page_publish` (`ws_ai_post_pages_publish()`).
- Every place whose plain words are the template's page title (heading, breadcrumb, a picture's alternative text: `ws_ai_post_pages_title_keys()`) takes the title: escaped in a content element, which is drawn raw, as it is in any other, which is escaped when drawn (`ws_ai_post_pages_formats()`). A title with tags is refused.
- The body place takes the article's HTML, cleaned by `pg_sanitize_rich_text()` (visitor profile); what was removed is told back; more than `WS_ASSIST_PT_TEXT_MAX` characters are refused with the length. Other places (a date, an author, a lead) keep the template's words, and the model is told to say so.
- The body place may change markup only because the writer names it in `__article_body`; a proposal cannot carry that key, as `ws_changes_input()` takes the kind's fields alone, so a job's propose_page stays words only.
- The card "Draft · Post" and the toast link the page editor (`pg_page_edit_url()`); publishing is the person's there.

Tests: `tests/workspace_ai_post_pages_test.php`.
