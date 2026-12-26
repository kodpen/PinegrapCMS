---
name: create-page-search-texts
description: Web Browser Title and Description on Create Page and Edit Page: one function draws both, what Create Page saves, why no Write with AI there, which other ways of making a page take them
module: forms
---

## Where are the two boxes?
- First in the Search Engine Optimization card of Create Page (`add_page.php`) and Edit Page (`edit_page.php`), above Include in Site Map. `pg_page_form_search_text_rows()` in `includes/forms/page_form.php` draws both rows (label, box, 255 characters at most, counter place) and `pg_page_form_search_text_counters()` the script call with their target lengths, for both screens.
- Before, Create Page asked the canonical address, noindex and the robots directives but not these two: a new page went out without them until somebody opened Edit Page.

## What does Create Page save?
- `page_title` and `page_meta_description` in the page INSERT, as typed and bound as `?` values; left empty, both are `''`, as every new page was before. A posted array is `''`.
- Nothing is refused: a posted text over 255 characters is cut by the column, as Edit Page's save does.
- After a refused save both come back as typed (`page-form-refused-save.md`).
- Edit Page shows both to whoever may edit the page; Create Page asks them of whoever may make one, with no right of their own.

## Why is there no "Write with AI" beside them on Create Page?
- The draft is written from the saved page's folder, headings and text (`ai-write-panel.md`), and a basic user may ask for one only on a saved page (`pg_ai_write_user_may()`). The rows take the button and the AI mark as arguments; Create Page passes none.

## Do the other ways of making a page take them?
- Site API and MCP: `POST /design/pages` takes `title` and `meta_description`.
- Duplicate Page copies both from the original (`duplicate_page_f.php`). The Page Design Studio's new page has its own dialog and page settings; its assistant's new page takes a title, no description.

Test: `tests/page_form_search_texts_test.php`.

Related: docs/memory/ui/page-shared-form.md, docs/memory/ui/required-boxes-and-seo-counter.md
