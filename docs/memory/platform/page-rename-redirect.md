---
name: page-rename-redirect
description: A renamed page's old address as a 301 short link to the page (2026.11.0): where it is offered, what is skipped, why a redirect of the page's own gives its name back
---

## What happens to the old address when a page is renamed?
- The visual designer's page settings and the classic page screen (`edit_page.php`) offer "Send visitors of the old address here (301 redirect)" under the name while it differs from the stored one, on by default. On save `pg_short_link_page_renamed()` (`includes/fn/short_link_redirects.php`) adds a short link: the old name in the stored form (`pg_short_link_path_name()`), destination the page, answer 301, link mode permanent.
- It leads to the page, not to an address, so after the next rename it still leads to the page; nothing chains.
- One link covers every language: the router takes the language prefix off before it looks for a short link, and `pg_short_link_location()` puts it back (`/en/old` -> `/en/new`).
- Who: the designer's full level (only it can rename) and role < 3 on the classic screen (short links are a manager area). The API, MCP and the AI editor send no `page_name_redirect`, so they add none.
- Folders have no address (a page's address is its name alone), so a folder rename needs nothing. A file's rename: `file-rename-redirect.md`.

## When is no link added?
- `pg_short_link_rename_problem()`: `unchanged` when the router finds the new name for the old one (`About` -> `about`, `a b` -> `a_b`: same `pg_short_link_key()` or stored form), since the link would answer at the page's own address and loop; `name` when no short link can have the name or a `*` would make it a pattern.
- `draft`: a draft never on the site under the old name. One taken off the site gets its redirect (`pg_page_was_on_site_as()`: a kept revision with that name outside Drafts). `taken`: a page, file or link has the old name by now. `off`: the box was off. `schema`: before 11.0.12.
- Both screens say what happened through `pg_short_link_page_renamed_messages()` (notes for a link added or removed, warnings for `name` and `taken`). The designer shows them as toasts. The classic screen files them with `pg_page_rename_notice()` (`includes/forms/page_form.php`, pure): under the form of the panel screen the save opens (form designer), or, since a site page shows no panel notice, it comes back to Edit Page with `send_to` kept and shows them there. Before, it dropped the answer and a skipped redirect went unnoticed (#5253).

## Why may a page take back a name its own redirect holds?
- The router reads short links before pages: a link `old` -> page left in place once the page is named `old` again would send every visitor round in a loop. So a 301/302 link to the same page does not hold its name (`pg_short_link_not_redirect_to_page_sql()`, used by `check_name_availability()`'s `ignore_redirects_to_page` and `pg_designer_page_name_taken_elsewhere($name, $page_id)`), and the rename deletes it (the new name as it came and in the stored form).
- The File Manager's rename (inline and Bulk Rename) and Mass Edit (Page Name grid, Find & Replace) pass it too and call `pg_short_link_page_renamed(..., false, ...)`: the page's own link goes, no 301 from the old name is added (no opt-out box there; Bulk Rename would add many links; an Undo would leave a reverse 301). Before, they refused the name as in use. The API's page write does not pass the option: there such a name is refused.

## What does it not cover?
- Addresses below the page (`/old-catalog/<product>`, `/old-blog/<record>`): only the page's own address is kept. A `old/*` pattern to `new/$1` can be added by hand; a URL destination keeps no language prefix.

Tests: `tests/short_link_redirects_test.php` (`renamed_page_*`), `tests/short_link_requests_test.php` (the screens' wiring). PRs: #1403, #4099 (File Manager and Mass Edit). `tests/page_form_save_test.php` (`page_rename_notice`).
