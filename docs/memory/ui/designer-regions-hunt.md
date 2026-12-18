---
name: designer-regions-hunt
description: Bug hunt of the Designer Regions screens (Create, Edit, Duplicate Designer Region, the All Designer Regions list): what was fixed, what read clean, what was left
---

## What was fixed?
- Edit Designer Region's save and delete read `$_POST['type']` and `$_POST['send_to']` bare: a request without them, or with either as an array, warned and went back to `view_regions.php?filter=all__regions` (or `all_Array_regions`). Both are read once through `pg_designer_region_posted_type()` (common or designer, anything else designer) and `pg_designer_region_send_to()` (text, '' for a missing value or an array) in `includes/forms/designer_region_form.php`.
- `edit_designer_region.php?send_to[]=x` ended in a TypeError from `h()` on the hidden send_to field; it now prints ''.
- A delete went back to the list of the type chosen in the Region Type select; it now goes to All Designer Regions, where the "Designer Region was deleted" notice belongs.
- A save that made the region a common region said "Designer Region was edited successfully" on All Common Regions; the notice names the type saved.
- Create Designer Region redirected to `$_SERVER['HTTP_HOST']` (the request's Host header) after a save; it uses `HOSTNAME` as the other screens do.
- Tests: `tests/designer_region_form_test.php`.

## What read clean?
- Access: all three screens and the list call `validate_area_access($user, 'designer')`; saves, deletes and Duplicate check the token; the list's quick edit allows roles 0-1 and checks the token (`pg_list_edit_request()`).
- Names: blank, over 100 characters, taken or holding "<" refused on Create, Edit and the list's quick edit (`pg_region_name_refusal()`, `pg_cregion_name_taken()`); the quick edit trims as the screens do.
- Duplicate: a missing, unknown or array id is "not found"; a common region goes to Duplicate Common Region; the copy keeps the content and takes a `[n]` name cut to fit 100 characters (`get_unique_name()`).
- Edit: not-found guard, the common-region hand-over, the stale-type guard, the shared component guard; delete removes the `users_common_regions_xref` grants; output is escaped (`h()`).
- Failed queries: `db_q() or output_error()`, `db()` ends the request on failure.

## What was left?
- A designer region made a shared component (category `cregion:<id>`, `designer-region-to-shared-component.md`) can be deleted; the component stays and the components screen still lists its source as "Designer Region". Product question: refuse the delete as a converted common region's is, or keep it (the two copies are separate after conversion).
- Edit Common Region has the same bare `$_POST['type']` and `$_SERVER['HTTP_HOST']` in its save redirect; `pg_send_to_url()` casts an array send_to to text with a warning on every screen. Outside this hunt's screens.
