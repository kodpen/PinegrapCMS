---
name: unit-test-crlf-checkout
description: Unit tests on a checkout with CRLF line endings (core.autocrlf on Windows): reading a source with pg_test_read_source(), which tests still fail there and why, how to try the suite on one
---

## Why did a test fail only on a Windows checkout?
- With `core.autocrlf` git writes the files with CRLF. A test that read a source with `file_get_contents()` and cut a function out of it up to `"\n}\n"` never found the end: `''`, half the file or a missing brace. On a converted copy 825 test files failed (#17691, fixed in #17790).

## How does a test read a source file?
- With `pg_test_read_source($path)` of `tests/helpers/source_reader.php` in place of `file_get_contents()`, whenever it searches, cuts or compares with a pattern holding `\n`; `pg_test_read_source_lines($path)` in place of `file()`; `pg_test_css_bundle_text($bundle)` in place of `pg_css_bundle_text()`. All give LF. `tests/source_reader_line_endings_test.php` feeds them a CRLF source.
- `pg_test_lf($text)` for the other side of the comparison: a needle the test writes over several lines, or what the product draws from a literal over several lines; both have the line endings of their own file. Better: write the needle on one line with `"\n"`.
- A script a test writes for a process of its own has no helper: it does the `str_replace("\r\n", "\n", …)` itself (`tests/on_account_market_order_test.php`).
- Pictures, archives and a file whose hash is checked are read with `file_get_contents()`.

## Which tests still fail on a CRLF checkout?
- A vendored file checked byte for byte (`leaflet_library_test.php`): the checkout really differs from the release.
- Product output or an input written over several lines in the test, compared as text: `mail_phone_width`, `prototype_viewer`, `price_history`, `country_form`, `api_console_events`, `designer_region_import`, `import_collection`. Nothing is cut there; `pg_test_lf()` fits when one is touched.
- Tests other open PRs held when the helper came (list in #17790), and `comments_widget_email` and `comments_widget_email_pages`, which use a function of the held `comments_widget_designer_test.php`. Whoever edits one of them next moves its reads to the helper.

## How is the suite tried on a CRLF checkout?
- In a scratch `git worktree`: end every line of the text files git tracks with CRLF (`perl -pi -e 's/\r*\n/\r\n/'`; a last line without a line ending stays so, or signed fixtures change), then `php tools/test.php` there.
