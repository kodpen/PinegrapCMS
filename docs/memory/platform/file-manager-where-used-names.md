---
name: file-manager-where-used-names
description: Which names a file's and a page's "Where used" search: the URL-encoded forms of a file name, a binned row's own name, a name inside a longer one
---

## Which forms of a file's name are searched?
- The name as stored and its URL-encoded forms (`pg_explorer_file_usage_name_forms()` in `includes/explorer/handle_file_usage.php`): an editor writes an older name with a space as `my%20photo.jpg`, or `a%2Bb.jpg` for a plus. Before PR #14536 only the stored form was searched, so such a file answered "Nothing on the site refers to this file." while pages showed it.

## What is searched for a row in the Recycle Bin?
- Its own name, not the parked `pgbin_<id>_<name>` one (`pg_explorer_usage_search_name()`, both the file's and the page's Where used): content still carries the own name, which a restore gives back. Before PR #14536 a binned file or page answered "not used" beside Delete permanently. Gallery photos and the settings are matched against the own name too.

## Does a name inside a longer one count?
- Yes: `logo.png` is listed for content naming `site-logo.png` or `logo.png.bak`. It errs on the safe side (kept, never deleted by mistake); a boundary rule would miss a path written encoded (`files%2Flogo.png`). A page's address is matched with boundaries (`file-manager-page-where-used.md`).

## Where are the tests?
- `tests/file_usage_names_and_sources_test.php`.
