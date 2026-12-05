---
name: bug-hunt-areas-comments-recent
description: Bug hunt of the Comments widget's recent mode, kind comments_recent (2026-12-05): no fault found; the gates, statements, merge, links and renderer that read clean
module: widgets_comments_recent
---

## What was the area?
- A list of recent comments: `includes/fn/widgets_comments_recent.php`, its dispatch in `includes/fn/widgets_comments.php`, `tests/comments_recent_test.php`; read against `get_page.php`, the record view's gate (`pg_sw_record_comment_context()`, `pg_sw_submitted_form_visible()`), the thread's SQL (`pg_comments_rows()`) and the page cache (`pg_page_cache_decide()`).
- Not read: the editor side in `style_designer.src.js` beyond the mode-off twin.

## What did it fix?
- Nothing: no fault that needs no decision was found.

## What was read clean?
- Who sees what: binned (the whole bin tree), archived (the page's own folder, as get_page.php), a closed folder (live `check_view_access()` without the registration and guest grant; private access expiry as get_page.php), the sign-in page types matching get_page.php's switch, comments off, classic and item-thread pages, nested record views, pending only for staff of the page, mine only signed in.
- Records: complete only, the access setting a strict part of the record page's (submitter_only follows user and form editor), the view's filters strict (a view filter on the address closes the source), the list's after them, a field-less filter row ignored, a viewer filter refused for nobody in particular.
- Mine: the account's id, the creation bound from `user_created`, stamped only on INSERT (sign-up, Add user, import) and only while 0, so an edit never moves it.
- Cache: a guest-mode or signed-in visitor's answer is never kept (`pg_page_cache_session_anonymous()`), so a guest folder's comments never reach an anonymous visitor; nothing else in the anonymous read touches the session.
- SQL: ids cast or digit-checked, title field names escaped, no empty `IN ()`, closed gates and null scopes send nothing; the rows are read again by id under the scope and checked against the picked page and thread.
- Merge: (time, id) in the order asked, repeats dropped, `more` from limit + 1 per source and 2k candidates.
- Links and text: `?r=` or the pretty address plus `comments=all&comment=<id>#c-<id>`, every value escaped once in the draw; the share control takes `__comment_url`.
- Renderer: nothing in a comment e-mail or for the search index, Preview and SEO anonymous, the Preview's sample account adds no 'mine'.

## What was left?
- `pg_comments_drop_mode_bindings()` and its twin look at text, href and src; `_apply_bindings()` also fills html, alt, value and poster. A node bound only through those to an off token prints an empty attribute, nothing more; not changed (the twin is the editor's).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/comments-widget-recent-gates.md
