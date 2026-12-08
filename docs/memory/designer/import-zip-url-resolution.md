---
name: import-zip-url-resolution
description: How the Import ZIP File screen resolves relative references (url_to_absolute.php), the PCRE2 failure that left imported pages with broken images/CSS/JS, and the resolver's rules
---

## Which resolver does each importer use?
- `import_zip.php` (Design › Import ZIP File, and the folder screen's ZIP modal) gives every archive entry the URL `http://example.com/<entry name>` and keys `$imported_items` by it. `<base href>` and every reference `update_imported_items.php` `resolve_url_for_update()` rewrites (tags, CSS `url()`, `@import`) go through `url_to_absolute()` (third-party RFC 3986 resolver, BSD).
- `import_design.php` (Import My Site) defines its own `resolve_url_for_scan()` (`parse_url()` based); `resolve_url_for_update()` prefers it when it exists, so that importer never reaches `url_to_absolute()`.
- The visual designer's HTML/ZIP import is a different path: `designer-import-validation-theme.md`.

## What was broken, and what was the symptom?
- On PHP 7.3+ (PCRE2) the `split_url()` pattern did not compile: `[a-zA-Z\d-.%]` reads `\d-.` as a range starting at an escape, which PCRE2 refuses. `url_to_absolute()` returned `false` for every URL, so after Import ZIP File no reference was rewritten to `{path}<name>`: the imported pages showed broken images, unstyled HTML, missing scripts and links to the old file names. Fixed in #548, guarded by `tests/url_to_absolute_test.php` (RFC 3986 5.4 tables).

## What are the resolver's rules now?
- A hyphen in a character class goes last (`[a-zA-Z\d.%-]`, scheme `[a-zA-Z\d+.-]`).
- Both addresses are stripped as a browser does (`url_strip_white_space()`): white space around dropped, tabs and line breaks inside removed.
- Path, query and fragment accept a space, raw bytes 0x80-0xff and the characters browsers take as they are (`[ ] { } | ^ ` " < >`): `görseller/ürün 1.jpg` or `photo[1].jpg` resolves to the archive entry's key. A backslash gives false. Percent-encoded references are not decoded (`decode` defaults to false): `g%C3%B6rsel.png` does not match the entry `görsel.png`.
- A host name accepts raw bytes 0x80-0xff: `https://örnek.com/x` is a host, not a relative path on the base.
- Dot segments follow RFC 3986 5.2.4 byte by byte: empty segments stay (`x//y.png`), a Latin-1 name resolves, `./g/.` -> `.../g/`. The base path is cut at its last `/` byte (`strrpos()`).
- An empty reference resolves to the base; a base without a path (`<base href="http://example.com">`) merges from the root.
- A `<base href>` that gives false: `import_zip.php` keeps the entry's own URL as the base.
- What differs from the published library, and what was left: `workflow/bug-hunt-areas-url-to-absolute.md`.

## How is a tag's reference read and rewritten?
- Through `pg_imported_tag_pattern($tag, $attribute)` (the first attribute of that name with white space before it) and `pg_imported_tag_set_attribute()` (that one attribute, once, value taken literally). Before #5121 the patterns took the last `src=` of the tag and rewrote every `…src=`, so `<img data-src="photo.jpg" src="placeholder.gif">` came out with both pointing at the placeholder (lazy-loading themes lost their images). Tests: `tests/imported_tag_attribute_test.php`.
- Lead, not fixed: a reference with no imported item reads `$imported_items[<url>]['name']` of a missing key, a PHP 8 warning per reference.

## What does a refused ZIP import leave behind?
- Nothing. `pg_di_entries_have_html()` refuses an archive without a page in the first pass, before any folder or file is written. Later, `$res['created']` lists the folders and files the import wrote; `pg_designer_import_undo()` deletes those files (row and disk) and each created folder that is then empty. It runs when no page could be read and in import_design_zip.php when no design came of it. Before, every refused try left an `Import / <project>` folder with its files.
