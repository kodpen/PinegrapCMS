---
name: file-manager-page-where-used
description: The File Manager's "Where used" for a page (explorer_page_usage): when it is asked, which ways of writing a link to the page count and which do not, when a hit links
---

## What does "Where used" list for a page?
- `pg_explorer_handle_page_usage()` in `includes/explorer/handle_page_usage.php` (the `explorer_page_usage` case), on demand from the panel button or the page's context menu (`loadFileUsage()` sends `page_id` for a page). The page's folder must be visible to the person.
- Every place that links to its address or keeps its id: `file-manager-page-where-used-places.md`.
- Nothing asks it before a page is deleted or renamed: only the panel button does. The delete questions name the live flows that mail the page (`page-delete-names-flows.md`). The question before a rename (`askFileRename()`) is a file's.

## Which ways of writing the link count?
- `/<name>`, a full address on this site's host (`HOSTNAME`, `HOSTNAME_SETTING`, with or without `www.` and a port), `{path}<name>` as the rich text editor stores it (`ui/rich-text-path-placeholder.md`) and `href="<name>"`; each with a language's directory before the name, the older `pages/` part, a query or an anchor, in any letter case, plain or URL-encoded.
- `pg_explorer_page_link_likes()` gives the LIKEs that narrow the rows; `pg_explorer_page_link_found()` keeps an address that ends after the name (quote, `?`, `#`, space, `\`, end, or the full stop of a sentence), so `/about-us` and `/about.html` do not count for `about`; `pg_explorer_page_link_start_ours()` reads what stands before the name.
- Another host, another folder of the host and a record under another page (`/blog/about`) do not count. Before (#19886) all three did.
- A record's address below the page (`/blog/first-post` for `blog`) does not count either: a rename breaks it, but it is the record's link.
- A page in the Recycle Bin is searched by its own name, not its parked one (`pg_explorer_usage_search_name()`).

## When does a hit link?
- By the edit screen's own check, as a file's (`file-manager-where-used.md`): the rule sits in the shared source, `pg_explorer_usage_text_sources()`. The records found by id alone: `file-manager-page-where-used-places.md`.

## Why?
- #5220: a page had no "Where used", so deleting or renaming one broke menus, links and settings silently.

## Tests?
- `tests/explorer_page_usage_test.php`, `tests/explorer_page_usage_places_test.php`.
