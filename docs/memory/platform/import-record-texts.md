---
name: import-record-texts
description: What becomes of an imported post's text and featured image in a record - pictures fetched, videos as links, {path}, plain text fields, one featured picture for many posts
module: importers
---

## How is the body prepared?
- Pictures through `pg_import_media_localize()` first; one that could not be fetched keeps its old address with a note (`import-media.md`). Then `pg_import_record_html()`: players become links, `pg_sanitize_rich_text($html, 'editor')` (the visitor profile drops a picture outside the site), and the site's own addresses go behind `{path}`, as the editor saves them.
- Before #24209 a fetched picture was stored as `/bowl.jpg`: the Site API gave it without the host, and a site moved into a folder lost it.

## What becomes of a video?
- A rich text field holds no `<iframe>`: the cleaner takes it away. `pg_import_record_players()` makes it a link that reads the player's title, else its address.
- WordPress shows a player for an address that stands alone on a line, in a paragraph or in the editor's embed block. `pg_import_wp_shortcodes()` makes each of them a link, as it does for `[embed]`; an address inside a sentence stays as it is.

## What does a plain text field take?
- `pg_import_record_plain_text()`: paragraphs apart by a blank line, a table's cells by a tab and its rows by a line. Before #24209 the words of two cells, or of a list in a list, ran together.
- It holds no picture: the report names how many of the post are not in it. The mapping step says so at the field before the start (`import-plain-field.md`). Which templates have a rich text field for a post's text: `designer/design-template-blog-post-rich-text.md`.

## What if the featured image comes after its post?
- The record gets an `import_items` row, kind `record`, key `picture-wait:<attachment key>#<record id>` (`pg_import_record_wait_key()`). Once the file is fetched, `write_file.php` calls `pg_import_record_attach_picture()`: every record that waits for it and has the picture field still empty gets the file, and the rows go.
- Before #24209 the key held no record id, so of several posts with one featured picture only the first got it.
- A row left behind (the fetch failed) makes the undo call the record's delete twice, which is harmless.

Tests: `tests/after_wordpress_moved_in_test.php`, `tests/import_record_test.php`.

Related: docs/memory/platform/import-records.md, docs/memory/platform/import-media.md, docs/memory/platform/import-wordpress.md
