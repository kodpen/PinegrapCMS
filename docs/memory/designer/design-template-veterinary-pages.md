---
name: design-template-veterinary-pages
description: Veterinary template 1.3.0 (veterinary-2): which blocks its home, services, pets, emergency, new clients and health plans pages place, their motion, what the theme check found, the test
---

## Which blocks does each page place?
- Home: `veterinary-hero` (`$vt_hero` in parts.php): a tile per `$species` (its `line`) opening `appointment?species=`, the emergency line as a `tel:` link, "Next free time" with See the booking calendar (`book_online`), never a fixed time. Then the services as Services (Icon Cards), the vets, the plans, the emergency band, owner stories, articles. The figures row and the pets row left the home (the tiles are the pets).
- Services: the service cards under the Services (Icon Cards) label; each card keeps its two buttons, so no stretched link.
- Pets: the pet cards, then `veterinary-ages` (`$vt_ages`, `vt-pet-ages`), then the two story bands.
- Emergency: Clinic (Care Guide) (`$care_level`, `pg-clinic-care` rules from the Clinic family, never changed here): the emergency line now (all `$emergency_signs`, `btn-danger`), see a vet today (the practice's `tel:`), book a visit; then On the way and Out of hours in one band.
- New clients: Steps (Numbered) from `$first_visit` (each with an `icon`), `veterinary-passport` (`$vt_passport`, `vt-passport`, Book a First Visit as a wellness exam), the three tiles, Ready.
- Health plans: the monthly plans on sale ([[design-template-veterinary-shop]]), then Good to Know, which rises on view.

## How does it move?
- `$fx`, `$rise` (slide-up on view, stagger 100) and `$fade_in` in parts.php set `props._fx`; the blocks keep the family's own effects (hero on load, passport scale, table rows fade).

## What ships in the User Styles?
- `pg_design_template_user_styles(array('veterinary-hero', 'veterinary-passport', 'veterinary-ages', 'clinic-care'), …)`. The `pvt-hero` wash was removed: the hero is on the page background, where small primary text keeps its contrast.

## What colour stays fixed?
- Only the care guide's emergency level: `pg-clinic-now` (red top edge and icon) beside the `btn-danger` number, the urgent cue [[design-template-veterinary-theme]] keeps. The middle level is not `pg-clinic-today` and has no `btn-warning`: yellow follows no palette.
- Theme check (2026-12-06): the six pages in deep-teal, pine, emerald × playful, pill × light, dark × 1440, 390 px (144 loads): no text under 4.5:1 (3:1 large), no sideways scroll, no PHP message, no console error.

## Which test covers it?
- `test_veterinary_assembly_pages_on_veterinary_blocks` in `tests/design_template_veterinary_assembly_test.php`: version 1.3.0, labels, one h1, `_fx` kept by `pg_fx_normalize()`, block rules shipped, four pet links, table shapes, the region, one urgent level, no yellow.
- The passport's table wrapper is `position-relative` (its hidden caption; `test_design_template_fit_pz_table_wrapper_holds_hidden_labels`).

Related: [[design-template-veterinary]], [[designer-blocks-veterinary]]
