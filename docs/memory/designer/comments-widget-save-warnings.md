---
name: comments-widget-save-warnings
description: Save warnings about a page's comments not drawn (block plus widget, two widgets, nested record widget, comments off; an e-mail page only two widgets): census, approximation, codes
---

## When does the save warn?
- `pg_designer_save_page()` (dry run and write; the editor toasts the dry run's) adds `pg_comments_save_warnings($tree, $comments_on, $name, $page_id, $email_page)` for a page whose tree validated, not one sent as unchanged. Never refuses.
- `pg_comments_tree_census()` (refs per id, comments_block regions; a placement is not walked into), `pg_comments_component_census()` (a query a level, 8 levels, 500 rows, each id once; type = `pg_sw_widget_kind()`, so a list of recent comments is no second widget), `pg_comments_page_census_facts()` -> widgets, blocks, nested_record, top_record. A Catalog Detail's own block is not counted while a comments widget sits on the page itself: the Catalog Detail drops its Reviews tab then (`_pg_civ_comments_block_will_draw()`), so a shop template's product page (starter product view + reviews widget) saves without `block` (#4901). `pg_comments_page_nested_record()` shares reader and decision (cache, result unchanged).
- Approximation: a component is read once (a header with the widget, placed twice, counts one).
- `pg_comments_save_warning_codes()`, in order, only with a widget: `block` (the widget claims the page), `widgets` (only the first draws), `nested_record` (a form_item_view only below the top level: fails closed), `off` (comments off). Texts: `pg_comments_save_warning_text()`.

## What does a comment e-mail page get?
- Only `widgets`: its widget draws the comment an e-mail names, whatever its own comments switch, block or record widget ([[comments-widget-email]]). Fact `email_page`: `pg_comments_is_email_page($page_id)`, one count of the pages naming it as their submitter or watcher e-mail page, asked only once the census finds a widget (not for every save).
- On a design's first save the pages name each other as `tab:<key>` and nothing is linked yet, so publishing a design template warned that comments are off on its reply e-mail page (#17757).
- `pg_designer_mark_comment_email_pages($pages)` (pure) sets `comments_email_page` on every page another one of the set names as its comment e-mail page (`pg_comments_email_page`); `pg_designer_save_page()` passes it as `$email_page`. Called by `pg_design_template_first_save_names()` (the editor's first save of a template) and `pg_design_template_install()`.
- A page of the set no other names, with comments off, still gets `off`.
- Left: an e-mail page added as a new tab to a design saved already gets `off` once; that save (`includes/designer_screen.php`) does not mark its tabs.
- No warning for a widget whose card has no link to the comment (every e-mail then sends the fixed markup): the canvas's E-mail state leaves it out with a note ([[comments-widget-email-design]]).

## How was it checked?
- `tests/comments_widget_designer_test.php`: tree census, census facts, warning codes and texts (e-mail page on the pure codes, no database), the save wiring, the order of the e-mail page check and the marking of a set's e-mail pages.
- Sandbox, MariaDB 10.11 (2026-10-25): an e-mail page with a widget and comments off warns nothing, a thread page `off`.
