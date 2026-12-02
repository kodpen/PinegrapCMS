---
name: write-a-post-blog-form
description: The blog form (config_text blog_form_page_id from a template's blog_new, else the form BLOG), the "Write a post" shortcut, the Add Submitted Form heading
module: blog_form
---

## Which form is the blog's?
- `pg_blog_form()` / `pg_blog_form_page_id()` (`includes/fn/blog_form.php`), read once per request. First the page in config_text `blog_form_page_id`, while it is still a custom form (`pg_form_page_sql()`) outside the recycle bin.
- Else the first live custom form named BLOG (upper-cased form name), the starters' blog, the rule `pg_cf_seed_sample_records()` uses. Else 0: the site has no blog form.
- With no database connection (the unit tests) it answers 0.

## Who writes `blog_form_page_id`?
- `pg_design_template_install()` (`includes/fn/designer.php`) on success, from its returned key-to-id map: the page keyed `blog_new` (`pg_blog_form_record_template()`). A template without that key leaves the row as it was.
- A template published from the editor's Choose a Template: `pg_design_template_prepare()` gives the `blog_new` page's form settings the mark `blog_form` (`pg_blog_form_template_form_settings()`), and `pg_cf_reconcile_page_form()` records the page when the save creates its form (`pg_blog_form_record_settings()`).
- Before, the editor's path recorded nothing, so "Write a post" opened the starter's BLOG form, whose posts the template's blog pages never list (bug hunt "blog writing path", 2026-12-02). Test: `tests/blog_form_test.php`.
- Sites installed from a template before this step have no row and fall back to the form named BLOG.

## Where does "Write a post" lead?
- The dashboard shortcut `write_post` (`pg_dashboard_v2_shortcuts()`, `includes/dashboard/v2/figures.php`) opens `add_submitted_form.php?page_id=<blog form>`. It used to open `add_page.php`.
- Its gate `blog_form` (`pg_blog_form_allowed()`) is the screen's own: a role under 3 or the Forms right, and edit access to the form's folder (`pg_folder_edit_access()`). At 0 the gate is shut, so the shortcut is left out of the greeting and "+ Add shortcut".

## What heading does Add Submitted Form show?
- With a form chosen, the heading is the form's name and "New" (`pg_add_submitted_form_heading()`, "{var:1}: New", escaped with `h()`), for every form, not only the blog. The pick list's heading stays "Add Submitted Form".

Related: docs/memory/ui/daily-work-drawing.md, docs/memory/ui/dashboard-v2-overview.md
