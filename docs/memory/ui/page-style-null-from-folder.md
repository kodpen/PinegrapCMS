---
name: page-style-null-from-folder
description: A page row whose page_style is NULL, '' or 0 takes its folder's style: who wrote NULL (Create Page, a basic user), how readers ask, what is seen without any style; #21762
module: forms
---

## What does an empty page_style mean?
- `page.page_style` may be NULL, 0 or a style's id; NULL and 0 both say "from the folder". `mobile_style_id` is NOT NULL and holds 0.
- `get_activated_style()` and `get_preview_style()` (`includes/fn/forms.php`) take NULL, `''` and 0 alike: they ask `!$style_id`, never `== 0`. The page render hands them `$row['page_style'] ?? ''`, and on PHP 8 `'' == 0` is false.

## What was the symptom? (#21762)
- Create Page left `page_style` out of the INSERT for a basic user, so the row held NULL. On PHP 8 the folder's style was never looked up: every visitor got a 200 with an empty body. On PHP 7 the page was shown.
- Now the INSERT names both style columns for every role: `pg_page_form_new_page_styles($role, $post)` (`includes/forms/page_form.php`) gives 0 and 0 for a basic user, whatever style the request names. Rows already stored with NULL are shown by the reader; there is no migration.

## How is a new reader written?
- In PHP: `(int) $row['page_style']`, or `!$style_id`. Not `!= '0'`: NULL counts as different from `'0'`, and the folder table of `includes/panel/explorer.php` drew a style icon without a name for such a page.
- In SQL: `(page_style = 0 OR page_style IS NULL)`. `pg_audience_returning_in_use_read()` lacked the second half.

## Which other ways of making a page were read?
- Duplicate Page, Duplicate Folder and the File Manager's copy: a NULL becomes 0 in the copy (the session's `sql_mode` is not strict).
- The Page Design Studio, the Site API and MCP, the assistant's new page and form, the page importer, design templates and bundles: all save through `pg_designer_save_page()`, which casts the style to an int.
- Site migration casts to int; Import Design, Import Zip and Duplicate Style write a style of their own. No page of the shipped starter site holds NULL.
- No other column of the Create Page INSERT differs by role.

## What is seen when there is no style anywhere?
- A visitor gets a 200 with an empty body; a signed-in administrator the same blank page with only the page toolbar in its corner. Only Edit Page says it ("Empty page", `create-page-hunt.md`).

Test: `tests/page_style_from_folder_test.php`.

Related: docs/memory/ui/create-page-hunt.md, docs/memory/ui/page-shared-form.md
