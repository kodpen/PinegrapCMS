---
name: page-messages-redraw-step
description: Data step of 2026.11.0 that draws the pages with a Messages element on the page itself again: which pages, why, the place in config_text, what the operator reads, the command line's path
module: page_messages_redraw
---

## Why is there a redraw step?
- Saving a page wrote the messages the editor's own session had waiting into `page.page_tree_code`, and every visitor read them (#22508, `messages-node-settings.md`). A saved body now keeps a placeholder, but an old body keeps the notice until somebody saves the page. The architect's answer: the update mends it, no operator has to read a note.

## Which pages does it draw?
- `upgrade_2026_11_0_page_messages_redraw()` calls `pg_page_messages_redraw_run()` (`includes/fn/page_messages_redraw.php`). SQL narrows to trees with the word `"messages"`; `pg_page_messages_in_tree()` then asks for a content node of that type.
- A `shared_ref` is not looked into: widgets and shared components are drawn at each request.
- Each page goes through `pg_designer_redraw_page()`, the same draw Rebuild Page HTML uses: the session's messages set aside, an equal body not written, tree, time and author untouched.

## How does it pause, and what does a second run do?
- One page at a time in id order; `install_slice_spent()` pauses it, the `config_text` row `page_messages_redraw` keeps the last page, the count and the names that failed, then `done`. A run after that draws nothing.
- To run it again on a dev DB, delete that row.
- The page cache is let go at the first page written.

## What does the operator read?
- How many pages were drawn again. A page whose draw throws does not stop the update: it stays as it was, and a to-do names it (open and save it). A failed statement stops the version as always.

## Why does the update from the command line read config.path?
- `php install/index.php automated_upgrade` had `PATH` from `SCRIPT_NAME`: `./`, or the file's folder. 319 of 3,393 template pages drawn by this step then named the "no image" picture under `./pinegrap/…`. `install/index.php` now takes the site's path from the database there.
- A step that draws a page is tried from the command line and over the web, and compared with Rebuild Page HTML.

## How was it checked?
- `tests/page_messages_redraw_step_test.php`: the pages taken, the pause, a cut at each write, the second run, a page that cannot be drawn.
- Sandbox, MariaDB 10.11 (2026-12-28): the 3,393 pages of the ready templates, each with the element added, are byte for byte the rebuild's after the update from the command line (relative and absolute path) and by its secret address. The rebuild of all of them takes 2.5 s.

Related: docs/memory/designer/page-html-rebuild.md, docs/memory/release/long-steps-place-in-database.md
