---
name: region-name-characters
description: A common, designer or dynamic region name may not hold "<": pg_region_name_refusal() refuses a new or changed one, a stored one still saves; page styles keep their names (#14009)
---

## Which characters may a region name not hold?
- `<`. The name sits between `<cregion>`/`<dregion>` tags and `get_page_content.php` reads a `<cregion>` name with `strip_tags()`, which cuts `top<nav` to `top`: the region was never drawn, or another region called `top` was drawn in its place (#14009). `get_page_content.php` keeps `strip_tags()`.
- `>`, `&`, `"` and `'` come back whole through the page's reading of a tag written as the screens show it (`'<cregion>' . $name . '</cregion>'`) and stay allowed (`tests/region_name_tag_test.php`).

## Where is it checked?
- `pg_region_name_refusal($name, $taken, $stored = null)` (`includes/forms/common_region_form.php`, pure): the shared `pg_region_form_name_refusal()` first (blank, too long, taken), then 'A region name cannot contain "<": the page would not find the region.'
- Callers: Create/Edit Common Region, Create/Edit Designer Region, Create/Edit Dynamic Region, the region list's quick rename (`pg_content_region_quick_update()`, `includes/fn/region_list.php`) and the API (`api_design_common_region_prepare()`, 422 on the name).
- Page styles (`custom_style_form.php`, `add_custom_style.php`) keep `pg_region_form_name_refusal()`: a style's name is never written inside a tag.

## What happens to a region that already has such a name?
- Only a new or a changed name is refused. On edit `$stored` is the row's name: a name equal to it saves untouched, so the region's content can still be opened and saved and the name corrected. Nothing renames it.
- Architect (2026-12-06): the regions' own check, not the shared refusal's; styles unchanged; stored names kept (#14009).
