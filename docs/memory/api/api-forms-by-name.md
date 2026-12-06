---
name: api-forms-by-name
description: GET /forms and GET /forms/{id} carry form_name, form_page_ids and form_submission_count: the page forms of one form name grouped as the dashboard groups them (FN2)
---

## What do the form reads say about a form name?
- Each form (one page) of `GET /forms` and `GET /forms/{id}` (and their MCP tools) carries `form_name` (`custom_form_pages.form_name`, `''` when none), `form_page_ids` (the page forms sharing that name, sorted, itself included) and `form_submission_count` (their submissions together). Fields were added, none removed: `id`, `submission_count` and the rest stay per page.

## Which pages share a name?
- `api_form_name_groups()` (pure) matches names trimmed and without case, as the form widget does (`designer/custom-form-shared-name.md`). `api_form_rows_with_names()` reads the pages of those names that have fields and are within the caller's reach (`api_form_owner_filter()`, a user's folders), so a user never learns of a page outside them.
- A form without a name, or one whose name no other page shares, is its own group: `form_page_ids` is `[id]` and `form_submission_count` its own count.

## Tests?
- `tests/forms_by_name_test.php`.

Related: docs/memory/ui/dashboard-v2-forms-card.md, docs/memory/designer/custom-form-shared-name.md
