---
name: import-page-heading
description: Content import: a page whose text has no h1 gets its name as the first heading (write_page.php); what counts as an h1, entities in a name, the design's header, an empty body
module: importers
---

## Why does an imported page start with its name?
- WordPress and the others keep a page's name apart from its text and let their theme print it. The imported page had the name only in the browser's tab and no heading at all (#24307).
- Architect (2027-01-01): a text without an h1 gets the page's name first as an h1; a text with one is not touched.
- `pg_import_page_headed()` (`includes/import/write_page.php`) does it, in the one writer of pages, so a WordPress and a Squarespace file get it alike. Records (posts) are not touched: their name is a field.

## What counts as an h1 already?
- `pg_import_page_has_heading()`: an h1 anywhere in the text with words in it, or with a picture that has an alternative text. An empty h1, or a picture without that text, is none: the name goes first and the empty one stays where it was.
- An h1 in a comment or in code shown as text is none.

## How is the name written?
- As text. `pg_import_page_title()` takes markup out and decodes entities first ("Tips &amp; Tricks"); the page's title, which stood raw in the tab before, uses the same name.
- It goes inside the `main` element when the text brings one, else first; the design's header and footer go round it afterwards.

## Can there be two?
- No header, footer or other shared part of the 57 shipped templates holds an h1 (444 parts read, 2027-01-01) (confirmed 1, 2027-01-01). A design of one's own whose header prints an h1 gives two; nothing looks for that.

## Which pages come out how?
- No text: the name alone. No name: no heading. The old home page is told from nothing in the file: a draft like the others, with its name ("Home").

Tests: `tests/import_page_heading_test.php`.

Related: docs/memory/platform/import-pages-without-design.md
