---
name: migration-design-outside-page-links
description: Migration screen Designs switch: a carried design's link to a page outside the design never keeps the source site's page id; mapped when the page was copied in the same run, else dropped and counted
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
- Other outside ids left raw by the same function (a reference, a folder, a form) follow the same rule when the fix finds any.

## Where does it stand?
- Not in the code on 2026-12-19; given out as one fix. Its PR removes this section.

Related: docs/memory/designer/migration-carries-designs.md, docs/memory/designer/migration-design-files.md, docs/memory/designer/page-link-by-id.md
