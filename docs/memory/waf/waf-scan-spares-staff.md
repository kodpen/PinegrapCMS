---
name: waf-scan-spares-staff
description: Whom the firewall's content scan and global limit spare - staff (waf_user_is_staff()), not every signed-in person; what the question costs and who is not staff for it.
---

## Whom do the content scan and the global limit spare?
- Staff (`waf_user_is_staff()`), like the sensitive limit and the ceiling on open requests. A signed-in person who is not staff is treated as a visitor (owner, 2026-12-26, `workflow/decisions-made-waf.md`).
- Why staff are spared: a region, a dynamic region, a style or hook code is HTML, JavaScript and SQL by nature, so the scan would refuse their daily work.

## Who is not staff here?
- `waf_panel_access_from_row()` names the roles, rights and folder edit right that count. A person let into the panel by something it does not name (packing alone, an ad region, a common region or a menu alone, a queue desk, a booking staff row, a volunteer programme, an application programme to review) is read as a visitor.
- The accountant's read-only right and the Workspace's finer rights only add to `manage_erp` and `manage_workspace`, so their holders are staff.

## What of someone given one common region or one ad region alone?
- Not staff, but the markup of that region is their work, so the scan leaves it out on the save of that very region (`waf_form_scanned()`): `region_content` on `save_region_content.php` for a granted common region, `content` and `caption` on `edit_ad.php` for an ad of a granted ad region. A new ad has no row yet: on `add_ad.php` the two fields are left out when the posted `ad_region_id` is a granted ad region (#21225). Before, an icon or a map embed was refused there.
- By the grant's own row (`users_common_regions_xref`, `users_ad_regions_xref`), never by the address alone; another region, another address, the form's other fields, the query string, cookies and headers are scanned. No limit and no country rule is lifted. `waf_panel_access_from_row()` stays as it is, as it decides other things too.

## Does a refusal with a signed-in session count towards a ban?
- Yes, as a visitor's does (architect, 2026-12-26).

## What does the question need, and what does it cost?
- The session and the database connection. At the router stage there is no session yet, so the answer there is "no" without a query; at the init stage `initialize_user()` has run.
- One user query, and one folder query for role 3, once a request; the sensitive limit asks the same thing, so with rate limits on nothing is added. A signed-out visitor costs no query.
- No connection or a failed query is "no" for now and is not kept: the request is scanned, never let through.

Related: docs/memory/waf/waf-architecture-and-phases.md, docs/memory/waf/form-submission-checks.md
