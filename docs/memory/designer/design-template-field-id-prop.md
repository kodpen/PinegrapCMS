---
name: design-template-field-id-prop
description: A template gives a field's id as the node's id prop, never in _attrs (never printed); App Studio app switch and 12 map search boxes fixed (#14259), the guarding test
---

## Where does a template put a field's id?
- In the node's `id` prop: `$el('input', …, array(), array('id' => 'lw-map-q', '_attrs' => …))`. `_render_extra_attrs()` prints the `id` prop and never an `id` given in `_attrs`, so a label's `for` pointing at such an id names nothing ([[designer-blocks-popup]]).

## What did it break before the fix?
- Mobile App Developer (App Studio) home, "Pick an app": the three app buttons are labels of hidden radios (`pma-app-pick-1…3`); with no id on the site a press checked nothing and the phone never switched apps.
- The Map of places search box (`<prefix>-map-q`) of Cafe, Clinic, Restaurant, Hotel, Real Estate, Library, Dealership, City Hall, Law, Marina, Pharmacy and Salon: its label named nothing, so a screen reader read an unnamed box and a press on the label did not focus it.

## What changed (#14259, issue #14245)?
- Each of those ids moved from `_attrs` to the `id` prop, and each template's version moved one patch (App Studio 1.2.1, Cafe 1.4.1, Clinic 1.5.1, Restaurant 2.0.1, Hotel 2.1.1, Real Estate 1.2.1, Library 2.1.1, Dealership 2.2.1, City Hall 2.1.1, Law 1.3.1, Marina 2.1.1, Pharmacy 2.1.1, Salon 1.4.1). Campsite and Car Rental had the same fault, fixed in #14234 (2.1.1 each).

## Which test guards it?
- `tests/design_template_field_ids_test.php`: no node of any template gives `id` in `_attrs`, and every label's `for` names an `id` prop on the same page or in the template's shared parts. Campsite and Car Rental are skipped there: their assembly tests check their labels.
