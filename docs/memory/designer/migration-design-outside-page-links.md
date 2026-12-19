---
name: migration-design-outside-page-links
description: Migration screen Designs switch: a carried design never keeps a source site's number; pages and folders mapped or dropped, records with no map (contact groups etc.) dropped and counted
module: site_migration
---

## What went wrong?
- The design export turns the ids of the design's own pages into placeholders and leaves a link's `_bindParams.page_id` to a page outside the design as the source's number (`_pg_dtc_tokenize_props()`). On the target that number names another page, or none: the link goes to a wrong page and nobody is told.

## What is the rule?
- Architect (2026-12-19, agent channel message 3849): on a migrated design a page id of the source never stays.
- The page was copied by the classic copy of the same run: the id becomes the target's id, from the classic copy's page id map.
- No entry in the map (the page was not migrated, or sits in the Recycle Bin or Drafts): `page_id` is dropped. The link keeps its fallback address, so it works when the target has a page of that address and reads as broken otherwise; it never opens a wrong page.
- The run's notice counts the dropped links for each design.

## Where is it done, and what stays?
- On the target. The source's answer does not change, so an older source that sends raw numbers is covered: every numeric `page_id` that is not a placeholder counts as a source id.
- "Turn into a template" stays on one site and keeps the number; the one serializer of `migration-carries-designs.md` is kept, and only the Migration's install call differs.
- The places read and the code: `migration-design-source-ids.md`.

## What about a record the classic copy does not carry?
- Architect (2026-12-19), continuing the rule: a source number never stays. A contact group has no map; on the target its number can name another group, so a form would add a person to the wrong list. That weighs more than a page.
- A contact group the design names is carried by name as `{{contact_group:<key>}}` by the export; only a number left raw (a group deleted on the source, or not named) reaches the target. It becomes 0 and the item reads as not set ("No group").
- The same for every other record without a map: a product group (`product_group_id`, `quick_add_product_group_id`, a placement's `product_group_id`), a calendar (`calendar_ids`, an id taken out of the list) and a form's fee product (`form.payment.product_id`, the fee goes off). A breadcrumb root (`catalog_listing_root_group_id`) is removed. Placeholders such as `{{product:<key>}}` stay.
- An emptied calendar list or a product group dropped to 0 never means "every one": the widget is marked not set and shows nothing (`migration-design-not-set-widgets.md`).
- Places swept (designer props, bindings, widget settings, placements, form settings): bindings carry only `page_id`; no designer prop holds a contact group. Menus and ad regions are named, not numbered. `filter_form_id` (My Account's one form) is a page and goes through the page map.
- The design's notice line counts each kind in its own sentence (dropped links, contact groups, other records) and names the pages and widgets to fix (`migration-design-not-set-widgets.md`).

Related: docs/memory/designer/migration-design-not-set-widgets.md, docs/memory/designer/migration-carries-designs.md, docs/memory/designer/migration-design-files.md, docs/memory/designer/page-link-by-id.md, docs/memory/designer/migration-design-source-ids.md
