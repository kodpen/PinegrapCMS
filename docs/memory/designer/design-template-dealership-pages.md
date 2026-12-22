---
name: design-template-dealership-pages
description: Car Dealership 2.2.0 (dealership-2, #13939): stock lists, vehicle, service and finance pages on the Dealership and general blocks with motion; theme check; test
---

## How is each signature page built?
- `vehicles`, `new_cars`, `used_cars` open on the Stock Finder (`$stock_finder(array('page' => key, ...))` in `parts.php`): the page title is its `h1`, the body styles and makes link the page itself, its own condition button is filled, all on load. Under it only the fuel links (and condition on `vehicles`), then the list fading in. The home calls it with no options and draws as before.
- `vehicle` (`vehicle_detail` widget): a centred head (bound condition · body, `h1` in `pg-dl-type`, summary, "Cash price" + `price_label`, Book a Test Drive and Apply for Finance with `?vehicle=`), `photo_1` in a 16:9 frame (zoom-out on load), bound year, mileage and power as `dl.pg-dl-figures`, the other photos rising, then the words beside a sticky (`_fx` sticky) price card holding Value My Car. Each request link is placed once (the vehicles test counts them).
- `service`: Hero (Image Background) (`hero-image-bg`, its rules now in the User Styles) with the h1 and Book a Service; the services on the Services: Icon Cards structure, rising; what every visit includes with the hours in one box.
- `finance`: a centred `pg-dl-type` head with the desk's three figures (`pg-dl-figures`: answer within 1 working day, as the finance request answers, terms 24–60 months, deposit from 0 %), the plan cards rising, how to apply on the Steps: Numbered structure, Good to know.

## Which blocks, and what was checked?
- Blocks reused: `dealership-finder`, `dealership-showroom` (its figures), `hero-image-bg`, `services-icon-cards`, `steps-numbered`, `cta-sticky` (sticky). None added.
- Theme check (2026-12-06): the six pages opened at 1440 and 390 px under royal, warm-mono, cobalt × corporate, layered, light and dark; no text under contrast and no fixed colour found. The vehicle spec's `gx-5` row pushed a phone screen sideways: now `gx-lg-5`. The old note's `alert-light` became a bordered box.
- Not done (designer): a record field drawn as a colour swatch (the Variant Picker would need it on the vehicle page); a background picture bound to a record field, so the vehicle page could open on a Showroom Panel.


## Which test covers it?
- `test_dealership_assembly_signature_pages_on_blocks` (assembly test): version, one h1, motion kept by `pg_fx_normalize()`, block rules shipped, no fixed colour class, the finder filtering each list page, the vehicle's bound figures and sticky card, the service hero and three finance steps.

Related: docs/memory/designer/design-template-dealership.md, docs/memory/designer/designer-blocks-dealership.md
