---
name: import-wordpress
description: WordPress WXR reader of the import framework: streaming walk, what each item becomes, skipped internals, comment threads, dates, shortcodes, cursor, mapping rows
---

## How is a WXR file read?
- `includes/import/wordpress.php`, the reader contract of `import-framework.md`. `XMLReader` walks `<item>` elements one at a time; each item's outer XML is read inside a wrapper that declares the namespaces again and parsed with SimpleXML. The whole file is never in memory.
- The head before the first item gives the old site's host (`base_site_url`, else the channel `<link>` as Squarespace has no other, `www.` dropped) as the source key prefix (`pg_import_wp_site_key()`); a multisite subsite (`base_blog_url` differs) by its own host and path, as every subsite numbers posts from 1 (#15156), the export namespace (WXR 1.0, 1.1 and 1.2 are in use) and the authors by login (`pg_import_wp_site()`).
- `pg_import_wp_reader()` opens the file with `LIBXML_NONET`, never `LIBXML_NOENT`; it leaves libxml's entity loader alone (#10528).

## What does each item become?
- post and every custom post type: `record`; page: `page`; attachment: `file` (`url`, caption, parent post). Source key `<host>:post:<id>` (Squarespace starts at id 0), comments `<host>:comment:<id>`.
- Left out: `nav_menu_item`, `revision`, block editor and customizer internals (`pg_import_wp_skipped_types()`), status trash and auto-draft. publish and inherit are published; draft, pending, future and private are drafts.
- A record's data: post type, status, old status `wp_status`, password flag `protected` (`import-records.md`), body, excerpt, time, slug, old link (for redirects), parent, author (login, display name, e-mail), categories, tags, and the featured image as the attachment's source key (`_thumbnail_id`): the file item may come later in the file, so the writer looks it up then.

## How do the authors come in?
- `pg_import_wordpress_open()` puts the authors of the site head first as `user` items (`<site>:author:<login>`), so a record finds its author's account.
- Mapping row `authors`: "As disabled panel users" or left out (names only, the items are skipped). `includes/import/write_user.php` makes a role 3 account with no password (algo 3) and `user_disabled_at` = the import time (`core/user-disabled.md`). An address an existing user holds makes no account: skipped and named.
- Undo removes an author only while it is still disabled with no password, passkey or provider; a taken-over account stays and the report lists it as Kept (`pg_import_unwrite_user()` answers `array('kept' => name)`).

## Which comments come in?
- Type comment (or empty) with approved 1 (published) or 0 (held, unpublished). Spam, bin, pingbacks and trackbacks are left out. `parent` is the source key of the comment answered, so threads are kept. Comments follow their post as separate items.

## How are dates, shortcodes and paragraphs read?
- `pg_import_wp_time()`: the GMT date when it is a date (drafts carry 0000-00-00), else the local date in the given zone, unknown zone as UTC.
- `pg_import_wp_shortcodes()`: caption keeps what it wraps, embed becomes a link, an address standing alone too (`import-record-texts.md`), gallery goes (its pictures are attachments); others stay as text.
- `pg_import_wp_autop()`: classic editor text (no `<p>` and no `<!-- wp:` block mark) gets paragraphs and line breaks as WordPress shows it; block editor HTML stays as it is, also with no paragraph block (#13340). The writer still passes the body through `pg_sanitize_rich_text()`.

## How does the cursor resume?
- The cursor: items read plus the last item's comments not yet handed out. The reader stays open within a request; a later one reopens the file and skips that many items.

## Which mapping rows does it ask for?
- The form (required), its fields for title (required), body, summary, date, featured image, categories and tags, the page and file folders, and authors.

Tests: `tests/import_wordpress_test.php` on `tests/fixtures/import/wordpress.xml`, `tests/import_user_test.php`.
