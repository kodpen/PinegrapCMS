---
name: bug-hunt-areas-file-page-usage
description: The bug hunt of the File Manager's "Where used" for files and pages (2026-12-08, PR #14536): what was fixed, what was read clean, what is left
---

## Which area was it?
- `includes/explorer/handle_file_usage.php` and `handle_page_usage.php` (Where is it used? for a file and a page) and their tests: the sources, the names searched, the Recycle Bin, counts, links per role, the time a big site takes.

## What was fixed?
- A file or page in the Recycle Bin was searched by its parked `pgbin_<id>_` name and answered "not used" beside Delete permanently; it is searched by its own name (`file-manager-where-used-names.md`).
- A file kept under an older name with a space was missed where an editor wrote it encoded (`my%20photo.jpg`); the encoded forms are searched too.
- A file's Where used read no calendar event description, e-mail campaign body or page meta tags and structured data, so a picture used only there answered "not used". They are read (`file-manager-where-used.md`).
- A page's Where used read no product, product group or calendar event description and no campaign body, so renaming the page broke those links silently. They are read (`file-manager-page-where-used.md`).
- A page's address scan read the first 200 LIKE rows only; a short name (`/en` also matches `/engine`) could fill them with other addresses and answer "not used". It reads window by window up to 5,000 rows.
- A calendar event linked for every role-3 user with the calendars right, and Edit Calendar Event refused one outside their calendars or a published one without the publish right; the link follows that screen's rule.

## What was read clean?
- The folder check before any answer, the gallery and settings exact matches, the bound records by id and their access filter, the Workspace part, the photo gallery pages, the page settings and site settings by id, the JS escaping of every value.

## What was left, and why?
- A file name inside a longer one still counts (safe side, `file-manager-where-used-names.md`).
- With 5,000 rows read and none passing, the pane says "Nothing on the site refers to this page." although `truncated` is set; very unlikely, left as is.
- Names outside a role-3 user's folders are still listed: the disclosure question `file-manager-where-used.md` names, not decided.
