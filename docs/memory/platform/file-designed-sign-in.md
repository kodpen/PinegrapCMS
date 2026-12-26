---
name: file-designed-sign-in
description: A closed file sends a signed-out visitor to the designed sign-in page (includes/file_sign_in.php), else to the classic screen; what a file request loads for it (#17811)
module: widgets_account
---

## Where does a closed file send a signed-out visitor?
- To the site's designed sign-in page with the file's address as `send_to`, as a page in the same folder does. `get_file_sign_in_redirect()` (`get_file.php`) asks `pg_file_sign_in_url()` (`includes/file_sign_in.php`), which asks `pg_sw_sign_in_url()`.
- Covers every redirect of `get_file.php`: private, registration and membership folders, a submitted form's attachment, a product form upload, a volunteer document, a team chat attachment.
- Symptom before (#17811): on a site made in the visual editor `/example-doc.pdf` opened `registration_entrance.php` or `membership_entrance.php`, out of the site's look.

## When does the classic screen stay?
- Guest folder: `registration_entrance.php?allow_guest=true` offers going on as a guest.
- The site's classic page of the type (login, registration entrance, membership entrance) is live: a file belongs to no design, so it follows the rule of a classic page (a page of a design asks its own design first: `designer/membership-designed-sign-in.md`).
- No designed sign-in page, or one in a folder the visitor cannot open.
- Maintenance mode holds: files are served then and pages answer 503, so the designed page would lock staff out; `index.php` keeps to the panel's own form.
- A picture or a style sheet inside a page is refused with 403 before any of this ([[waf-subresource-sign-in-fetches]]).

## What does a file request load for it?
- Nothing, unless it is redirected. `includes/file_sign_in.php` then loads the modules the lookup lives in (seo, content, designer, widgets, widgets_account, designer_preview_render, maintenance_mode).
- `includes/fn/core.php` cannot be loaded beside `get_file.php`: both declare `db()`, `escape()`, `output_error()`. The three functions of it the lookup calls (`e()`, `encode_url_path()`, `pg_schema_has()`) are carried in the include.
- A new function call in `pg_sw_sign_in_url()` or below it must live in one of those modules or be carried too; `tests/file_designed_sign_in_test.php` runs the lookup in a process without `functions.php` and fails otherwise.

Related: docs/memory/designer/membership-designed-sign-in.md, docs/memory/platform/router-no-functions-php.md, docs/memory/platform/maintenance-mode-sign-in.md
