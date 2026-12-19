---
name: common-region-request-fields
description: Edit Common Region reads the posted type and send_to through pure helpers, returns to the right list, and pg_send_to_url() ignores an array send_to
module: core
---

## How does Edit Common Region read the posted type?
Once, through `pg_common_region_posted_type($_POST)` in `includes/forms/common_region_form.php`: 'designer' only for the value `designer`; a missing field, an array or anything else is 'common', the type the screen edits. A shared component's save is always common.

## Which list does a save or a delete return to?
A delete goes to All Common Regions with "Common Region was deleted successfully". A save goes to the list of the type saved, and its notice names that type ("Designer Region was edited successfully" when Region Type was changed to Designer).

## What was the symptom?
A request without `type`, or with `type[]=…`, warned in PHP 8 and went to `view_regions.php?filter=all__regions` (or `all_Array_regions`). A delete after the Region Type select was changed went to All Designer Regions; a save that made the region a designer region said "Common Region was edited successfully" on the designer list.

## How is send_to read?
The hand-over of a designer region to its own screen reads `send_to` through `pg_common_region_send_to()` (trimmed text, '' when missing or not a scalar). `pg_send_to_url()` in `includes/fn/core.php` treats a non-scalar `send_to` (`?send_to[]=x`) as none and returns the fallback, without the "Array to string conversion" warning on every screen that calls it. Tests: `tests/common_region_form_test.php`, `tests/send_to_url_safety_test.php`.

## Which host do the redirects use?
`HOSTNAME`, as the rest of the panel: Create Common Region's save, the shared component conversion and the save/delete return no longer use the request's Host header (`$_SERVER['HTTP_HOST']`). The same fixes on the Designer Regions screens: `designer-regions-hunt.md`.
