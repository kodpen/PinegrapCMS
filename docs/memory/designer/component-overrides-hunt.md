---
name: component-overrides-hunt
description: Bug hunt of a shared component's per-place values (2026-12-18): the model and its JS twin, the site drawing, copies; a template or My library item lost variants, options and a place's values
module: component_overrides
---

## What was the area?
- `includes/fn/component_overrides.php` and its twin `assets/js/pg_component_overrides.js`, the site drawing (`_pg_shared_refs_replace()`, `pg_co_place_tree()`), the canvas (`_sdPlaceDraw()`), the copy paths (`_sdCoCopyFields()`, Duplicate, Paste, Alt+Drag), the save's cleaning, and the two exports that carry a design away: a template made from a design (`pg_dtc_tokenize_tree()`) and a My library item (`_pg_library_portable()`).

## What did it fix?
- Template made from a design: every node lost its `_id`, but a variant (`_variants[].nodes`) and an option (`_options[].node`) name nodes by it, so "Dark" or a "Size" switch drew nothing on a design made from the template. A node the root names keeps its `_id` now (`pg_co_named_node_ids()`); opening the template keeps an `_id` already there.
- My library item: the same loss of ids in the component it carries, fixed the same way.
- My library item: a placed component kept only its name, so the inserted copy drew the component's own words, variant and option values. The placement keeps `_place`, `_variant` and `_choices` (`pg_co_place_prop_keys()`), as a template already did (`pg_dtc_place_prop_keys()`).
- Tests: `tests/component_overrides_hunt_test.php`.

## What read clean?
- Field ids are props, not node ids: a node moved by drag or "Move…" keeps its place values; a copy gets new ids (`_sdCoCopyFields()`), a placing node copied keeps its `_place`.
- A closed field or removed node: `pg_co_safe_values()` draws only values an open field takes; the Publish check lists the rest.
- Escaping: a text value goes where the component's text goes, with `<!--pg-` and `<?` made inert; a link or picture is printed through `h()`, which also encodes `&` so an entity without `;` cannot form `javascript:`.
- Nested components are not entered by apply, variant or options; a nested place's own marker draws it.
- Twin: kinds, ids, order, apply, safe values, variants and options answer alike. The JS decodes entities only in a browser (a textarea); in Node it reads the text as given, which the twin test does not rely on.

## What was left?
- Copying an element inside a component gives it a new `_id`, so a variant that names the original does not change the copy: a copy is a new element.
