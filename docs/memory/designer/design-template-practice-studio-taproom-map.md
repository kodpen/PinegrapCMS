---
name: design-template-practice-studio-taproom-map
description: Veterinary, Film Studio and Craft Brewery templates: the map of places on their location, studio and taproom page, the staff form behind it, which sample places it opens with.
module: designer
---

## Where is the map?
- Veterinary `location` (`practice_places`), Film Studio `studio` (`studio_places`), Craft Brewery `taproom` (`taproom_places`): the "Map of Places" component drawn by `$map_block()` in each `pages_public.php`, with a search by town, postcode or name and the list of places under it. `maps` is in `features`, `locations-map` in the User Styles.

## Where do the places come from?
- Records of the staff form `place_entry` (private, widget `place_form`), opened from the staff area ("Add a Place") and the staff bar. Each template opens with two sample places from parts.php: the business itself and a bus stop, a loading dock or a ferry pier.
- A record needs its latitude and longitude to have a marker; without them it is only a card in the list. While Maps is off the list still stands.

## Which test covers it?
- `tests/design_template_practice_studio_taproom_map_test.php`: the marks `pg_map.js` reads, the list's source, the private form with every field of the samples, numeric coordinates, the styles and the feature.

Related: docs/memory/designer/design-template-veterinary.md, docs/memory/designer/design-template-filmstudio.md, docs/memory/designer/design-template-brewery.md
