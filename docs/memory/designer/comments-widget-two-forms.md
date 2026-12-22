---
name: comments-widget-two-forms
description: A product page's reviews and questions widgets keep apart: form state, Messages, form id and anchor, field ids and labels, which comment each form answers, the Reply script's scope
module: product_questions
---

## Why must the two forms keep apart?
- The store, boutique, bookshop and hello templates place a reviews widget above a questions widget on the product page; both draw a form posting to add_comment.php. They once shared one liveform (`add_comment`), one Messages name and the id `software_add_comment`: the reviews widget, drawn first, printed a refused question's error, refilled its own form and used the state up (#7567), and staff's Reply under a question filled the reviews form, storing the answer as a hidden plain comment with no answer e-mail (#7566). Fixed in #PR.

## What names does each form use?
- `pg_product_question_form_names($kind)` (pure): kind `question` gives state `add_question` and anchor `software_add_question`; anything else `add_comment` / `software_add_comment`.
- add_comment.php opens its liveform under that state (from the posted `kind`) and sends each refusal back to that anchor.
- `_render_system_widget_comments()` reads that state, names its Messages node after it (`_pg_inject_messages_node()`, `pg_comments_stamp_form_messages($tree, $name)`), gives the form that id (form ctx `anchor`) and ends its reply and cancel links there (`pg_comments_widget_link_values(..., $anchor)`).

## How do the fields' ids and labels keep apart?
- `pg_comments_page_own_ids($html, $pages)` (`widgets_comments.php`, pure): the first thread drawn on a page keeps every id (`comment_message`, `comment_rating_1`, `software_watcher` …), so a page with one form is unchanged. In a later one an id the page already has gets `_form2` (`_form3` …), with the `for`, ARIA, `href="#…"` and toggle targets that name it. The ids seen sit in the pass's record under `'ids'` (`pg_comments_widget_pages()`).
- The classic block of `get_page_content.php` goes through it too: it can stand beside a questions widget or in a second region. Its send lock and publish list find their own form, not an id.
- Scripts lock the second watch and open-or-close form by the id's start (`form[id^="software_watcher_form"]`). CSS for a field of both forms goes on a class or `[name="message"]`, not on `#comment_message`.
- Symptom before (#17532, PR #17537): both text boxes had the id `comment_message`, so the question's label pointed at the review's box. Tests: `tests/comment_form_own_ids_test.php`.
- A refused question says "A question is required." (add_comment.php took the page's label, "review"); the moderators' mail still uses the page's label.

## Which comment may each form answer?
- `pg_product_question_reply_fits($questions, $parent_kind)` (pure): the questions form only a question; the reviews form never a question or an answer. A `?reply_to=` or kept `parent_id` of the other kind is dropped (`pg_product_question_state()` reads the kind).

## How does the Reply script pick the form?
- `software.init_comment_actions()`: the nearest ancestor of the control that holds a `form[data-pg-comment-form]` is the scope; the form, `[data-pg-comment-reply-to-name]` and `[data-pg-comment-replying]` are looked up inside it (src and hand-made min twin).

## Where is it tested?
- `tests/product_questions_test.php` (names, reply rule, wiring of add_comment.php, the renderer and both JS files); `comments_widget_test.php` (form id, reply link anchor).
