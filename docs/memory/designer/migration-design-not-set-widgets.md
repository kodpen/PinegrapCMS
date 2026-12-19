---
name: migration-design-not-set-widgets
description: Migration Designs switch: a widget whose product group or calendars were dropped is marked not_set and shows nothing until chosen again; the notice names the page and widget
module: site_migration
---

## What is the rule?
- Architect (2026-12-19, agent channel note 39): a dropped number never widens what is shown. A calendar widget whose `calendar_ids` list becomes empty, or a catalog whose product group drops to 0, reads as "not set" and shows nothing.
- On a site's own widget an empty `calendar_ids` means every calendar and `product_group_id` 0 every product (the design templates rely on it). The carried design's empty value is the same state, so it is marked instead of changed.

## How is a widget marked, and how does the mark go?
- `pg_migration_design_source_ids()` (through `_pg_migration_map_widget_config()`) adds `not_set => ['product_group_id' | 'calendar_ids']` to the widget's settings, or to a placement's `props.placement`, when a drop left that setting empty. A site's own 0 or empty list is never marked.
- `pg_sw_not_set_holds()` (`widgets_placement.php`) is true while a marked setting is still empty; the render door of `_expand_system_widgets()` then draws nothing, for the widget's settings and for the placement's values. `pg_sw_placement_clean()` keeps a placement's mark only for its own keys and only while the value is missing.
- In the editor, `_swNotSetWritten()` takes a key out of the mark once the person writes that setting (`_patchSysCfg()` compares before and after; `_swPlacementSet()` on the key written). Choosing a group or calendar shows it; ticking and unticking gives "every calendar" back on purpose.
- A dropped breadcrumb root (`catalog_listing_root_group_id`, 0 = the whole catalog) is removed instead, so the root comes from the catalog page's own group.

## What does the notice name?
- After each count sentence the design's notice line names the places, from `places` in the answer: "Check the links on …", "Choose a contact group again on …", "Choose them again on …; a catalog or calendar left not set shows nothing until then."
- A place is the page "<page name>", the <widget type label> widget on the page "<page name>" (the template page the widget sits on; none when it sits on several) or the shared component "<name>"; each once, ten at most, then "and N more" (`pg_migration_design_places_text()`).

Related: docs/memory/designer/migration-design-outside-page-links.md, docs/memory/designer/widget-placement-settings.md
