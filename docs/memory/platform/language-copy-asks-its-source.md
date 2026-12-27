---
name: language-copy-asks-its-source
description: A picture's copy in a language of the site (file_translation) opens to whoever may open its source: the three places that ask, a source that is gone, caching, what it costs a request
module: file_open, files
---

## Who may open a picture's copy in a language?
- Whoever may open the picture it was drawn from, asked at each request; it has no rule of its own (architect, 2026-12-27). With the source gone it opens to nobody: get_file.php answers 404.

## Where is it asked?
- `pg_file_open()` through `pg_file_open_source_answer()`: get_file.php with its sizes (`?w=`), and every door that hands a file on.
- `pg_record_file_anonymous_access()`: og:image, feeds and what else publishes an address to everyone.
- `pg_files_public_sql()` through `pg_files_open_source_sql()`: the API's files, pictures laid under a drawing. A copy of an upload is never in it, as no upload is.
- A new rule on files asks one of the three; none reads the copy's own folder or attachment mark.

## What of caches?
- A copy of an upload is sent `private`, as the upload is (`upload` in the answer of `pg_file_open()`). A copy a shared cache took before the update can stay there up to a week.
- A kept page may still name a copy's address until it is made old; the address asks each time.

## What does it cost?
- No query more for a file that is no copy: get_file.php reads `copy` with the file's row. Elsewhere one query for all files asked.

Tests: `tests/file_open_test.php`, `tests/language_copy_everyone_test.php`.
Related: docs/memory/platform/file-copy-chat-attachments.md, docs/memory/core/picture-text-overview.md
