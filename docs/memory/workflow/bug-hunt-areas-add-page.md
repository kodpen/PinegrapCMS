---
name: bug-hunt-areas-add-page
description: Bug hunt of the Create Page screen (add_page.php, 2026-12-06, PR #14089): page names the router answers or a browser rewrites, fixed; what read clean
---

## Which area did the hunt read?
- `add_page.php` and what it calls for a new page: `pg_page_form_clean_name()`, `check_name_availability()`, the folder, type and style checks, the type properties and links, the index flags, the redirect after saving.

## What was fixed?
- A name starting with `/` or `\` gave the address `//name`, read by a browser as another host: links to the page left the site. Leading slashes are dropped (`ui/page-name-address-characters.md`).
- A `.` or `..` path part (`a/../b`) is resolved away by the browser, so the page never opened; it becomes `_` / `__`.
- A tab or line break inside a hand-posted name was saved into the address; control characters become `_`.
- `check_name_availability()` let a page or file take a name `router.php` answers itself first: `pages/…` and `files/…` (old-address redirect), `mcp.php`, `mcp_compact.php`, the `.well-known/` OAuth and `pinegrap.json` documents. `pg_page_name_router_reserved()` (`includes/fn/core.php`) refuses them beside `sitemap.xml` and `robots.txt`.

## Which names are not refused, though the router may answer them?
- `llms.txt`, `site.webmanifest`, `apple-touch-icon.png` and `site-icon-NN.png` are answered only while their feature is on; a file of that name is common in the file manager, so they were left as the router's own note says ("switched off, the name goes on").

## What read clean?
- Create pages right for role 3, folder edit access on the posted folder, the Workspace and bin folder refusal, the token check, the type a role may set (`pg_page_type_user_may_set()`, else standard), style ids checked for role < 3 and ignored for role 3, the contact group, private folder and custom form access of role 3, escaped names in the errors, the redirect (built from host and path, `send_to` through `pg_safe_back_url()`).
- A query failing after the page row is written still leaves the page without its type row (`output_error()` inside `create_or_update_page_type_record()`); the session is not strict, so a bad value is stored, not refused, and no case was found that fails there.
