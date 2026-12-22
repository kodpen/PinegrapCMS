---
name: workspace-ai-post-document-card
description: The document card's "Save as a draft post" in a talk with Pinegrap AI: one home a button, more a menu, the fields a document fills, draft_post's writer, never live
---

## What does it do?
- On the card of a document Pinegrap AI wrote (Save as note, Send to channel, Download as PDF, Open): "Save as a draft post", a button where the reader has one home, a menu of the homes where more; none when Pinegrap AI's key or the reader lacks both `forms:write` and `pages:write`. PP14 of `plans/pinegrap-ai-claude-parity-steps-4.md`. A folder of article pages is one of the homes too: `workspace-ai-post-pages.md`.
- The homes are find_post_homes' with a body field (`ws_ai_posts_card_homes()`), read once a talk's lines are drawn and only when an answer holds a document; the card gets them as `post` (`ws_ai_posts_document_offer()`, words included, so `pg_assistant_panel_words()` is untouched).
- The window: Where (the home), Title, the first lines; its "Save as a draft" sends `ws_talk_post_draft` (home, title, text). The writer is draft_post's (`ws_ai_posts_write()`): saved for later, the draft status. The toast "Saved as a draft post." links "Open the post".
- Fields: the title goes to the role title field, else one named title or subject, else the first text box; the body to the first rich text field, else the first text area (`ws_ai_posts_document_fields()`). The Markdown is drawn by `pg_markdown_html()`; a first heading that repeats the title is left out. A text area that is not rich text gets plain text, not tags (`ws_ai_posts_document_plain()`).

## Where is it?
- `includes/workspace/ai_posts.php` (the `ws_ai_posts_document_*` functions, `ws_ai_posts_card_homes()`), the offer added in `ws_talk_extras()` (`assistant_talk_cards.php`), the action in `includes/workspace/actions.php`, the button and menu in `postButton()` / `postDocument()` of `assets/js/pg_assistant_cards.js`.
- Tests: `tests/workspace_ai_posts_test.php`.
