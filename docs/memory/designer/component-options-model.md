---
name: component-options-model
description: Options of a shared component (DSO6): props._options on its root, props._choices on a place, the first value as default, the site and canvas drawing, the save's cleaning
module: component_overrides
---

## What is a component option?
- A shared component's root may keep up to twelve options in `props._options`. Each is a switch or a list of choices that sets a class or an attribute on one element inside: `{id, label, kind: 'switch'|'choices', node: <element _id>, set: 'class'|'attr', attr (attr only), choices: [{label, value}]}`. No table or column.
- A switch keeps two values, off first; choices keep 2 to 12. A class value is one or more class names (`[A-Za-z0-9_-]`, others dropped); an attribute value is a string of at most 200 characters, and `''` leaves the attribute off.
- An attribute must pass `pg_co_option_attr_ok()`: `data-*` (not `data-pg-*`), `aria-*`, or role, title, target, rel, loading, hidden, lang, dir, tabindex. Never `on*`, style, href, src, id or class.
- Ids are field ids (`pg_co_valid_field_id()`); a new one is `pg_co_new_field_id($taken, 'op_')` (JS `newFieldId(taken, 'op_')`).

## What does a place keep?
- `props._choices` on its `shared_ref`: option id => the chosen value's index (a switch 0 or 1; `true`/`false` read as 1/0). The component's tree never changes for a place.
- A place with no choice, or a choice past the option's values, draws the option's first value (plan screens doc: "A use with no choice takes the option's first value").
- `pg_co_clean_choices()` keeps the shape only (valid id, index 0 to 11, at most 12); the save runs it in `pg_co_clean_tree_places()`. `pg_co_choices_kept($tree, $choices)` also drops a deleted option's choice: the editor runs it when it writes a place (DSO7), so a deleted option's choices leave a use at that use's next save.

## How is it drawn?
- `pg_co_apply_options($tree, $choices)`: on each option's element every value of the option is taken off, then the chosen one is put on (class names added to `cssClass`; the attribute written in `_attrs`, any case of the name replaced). A placed component inside is not entered. No option: the tree as given (JS the same object).
- Site: `pg_co_place_marker($values, $variant, $choices)` carries `_choices`; `pg_co_place_tree()` applies the variant, then the options, then the values. `_expand_shared_refs()` draws the component's own drawing with the first values, and `_pg_shared_refs_replace()` reuses it when a place's tree equals that drawing.
- A component with no option, and every page saved before, draw byte for byte as before.
- Canvas, Preview and code view: `_sdPlaceDraw()` applies `_sdPlaceChoices()` after the variant; it loads the part 'overrides' the first time a component with options is drawn. Detach bakes the choices into the copy (`_sdDetachPlace()`).
- A template keeps `_choices` with the place (`pg_dtc_place_prop_keys()`).

## What is not here yet?
- The "Options" section in the component's edit mode and the rows a use shows in Content are DSO7 (`plans/designer-open-items-screens.md`).

## Tests?
- `tests/component_options_test.php`: cleaning, apply, choices, marker, site, save, canvas wiring, and the twin in Node.
