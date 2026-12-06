---
name: page-name-address-characters
description: What a page name loses on Add Page, Edit Page, Mass Edit and quick edit: space, &, ?, %, +, control characters become _; leading slashes and . or .. parts; why
---

## What does the classic page form do with the name?
- `pg_page_form_clean_name()` (`includes/forms/page_form.php`) turns spaces, `&`, `?`, `%` and `+` into `_`; Add Page, Edit Page, Mass Edit (`pg_page_form_bulk_name()`) and the Pages list quick edit all go through it. The rename box of Edit Page reads the typed name the same way (`bindPageRenameRedirect()`, `backend.src.js`).
- The name is cleaned, not refused, as spaces always were: "Sorular?" is saved as `Sorular_`.
- Since the Create Page bug hunt (#14089) it also turns control characters (tab, line break, `\x7F`) into `_`, drops leading `/` and `\` (a name of nothing else is refused as blank) and turns a path part that is only `.` or `..` into `_` / `__`.

## Why these three?
- The name is the page's address, and IIS decodes the path before PHP reads it (`ascii-names-in-urls-iis.md`). A `?` sent as `%3F` reached the router as `?` and cut the name there: the page saved, but every link the panel gave for it answered 404.
- IIS request filtering refuses a path holding `+` (raw or `%2B`) or a `%` followed by two hex digits (`%2520` once encoded) as a double escape while `allowDoubleEscaping` is off, its default (neither `web.config` nor `server_config.php` sets it): its own "HTTP 404.11" before PHP runs, right after a successful save. Turning the setting on would loosen the filtering for the whole site, so the name rule is the fix.
- Symptom before (#8984, #9055): `pg-test-soru?isareti`, `pg-test/alt yol?x=1#y%20&z.php` and `pg-test-arti+isaret` were saved and never viewable.

## Why leading slashes and dot parts?
- A name `/evil.example` gave the address `//evil.example`, which a browser reads as another host: every link to the page (menus, the panel's View) left the site, and the form designer's `send_to` became `//evil.example`.
- A browser resolves `.` and `..` parts before it asks: `a/../b` is requested as `/b`, so the page never opened. `...` or dots inside a part are kept.

## What is kept?
- `#` (`%23` reaches the router whole) and `/` inside or at the end of the name outside catalog and catalog detail pages.
- A page saved earlier with `?`, `%` or `+` keeps its name until it is saved on Edit Page, which then renames it to the `_` form.
- The API's design resource refuses `? # % \ < > "` and control characters with a message instead (`api_design_page_name_in()`); the Page Design Studio's own save (`pg_designer_save_page()`) refuses `?`, `%`, `+` and control characters in a name given now (`designer/designer-page-names.md`, #9106).

Tests: `tests/page_form_save_test.php`, `tests/mass_edit_page_name_test.php`.
