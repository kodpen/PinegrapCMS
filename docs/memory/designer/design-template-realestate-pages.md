---
name: design-template-realestate-pages
description: Real Estate template 1.2.0 (realestate-2): home, lists, listing page, neighbourhoods and area pages on the realestate- block family, motion, what was left out, the sandbox check
---

## What does each page place?
- Home: the Real Estate: Search Hero (`$search_hero`, `pages_public.php`), the featured listings, the Neighbourhood Guide with three neighbourhoods (`$area_guide`), services, how buying goes, agents, the clients' words with `google_reviews`, Market News, the valuation band. The figures band left the home (it stays on about and services).
- The hero's search panel (`$search_panel`): Homes to Buy (`btn-primary`), Homes to Rent (`btn-secondary`), All Listings, all six kinds of home and all five neighbourhoods as `{{page:listings}}?type=` / `?area=` links. The pinned listing is the `seaview` sample (title, `$385,000`, 2 bedrooms, 1 bathroom, 95 m²), text the operator edits: no record is read.
- `buy`, `rent`, `listings`: the same panel with an All link first, aimed at the page's own list (`$search_panel($key, true)`), replacing the old filter chips.
- `neighbourhoods`: the guide with all five cards, no link under them. A card's name links `{{page:area_<key>}}`, Homes here `{{page:listings}}?area=`.
- `area_<key>`: the side card is a `pg-realestate-area` (typical prices, `pg-realestate-costs`, On foot, the agent), `h-auto` so it ends with its content.
- `listing` (`listing_detail` in `listings.php`): title, neighbourhood, photos, then the Key Facts structure: `dl.pg-realestate-facts` of eight record fields (deal, type, status, area, bedrooms, bathrooms, size, agent) beside the `pg-realestate-aside` price card (price_label, Ask for a viewing with `?listing=`, Book a Viewing Online, Call the office, the agent). The badge row is gone: deal and status are facts now.

## Where do the guide's figures come from?
- `$areas` in `parts.php`: `buy_m2`, `rent_from` and `walks` (three `$walk(icon, lang('Sea {var} min'), minutes)` each), reusing the block's keys; hillside and business added `$3,700`, `$3,100`, `from $3,000`, `from $1,100`.

## What was left out, and why?
- The energy scale and the price a m² of the Key Facts block: the Listings form has no such fields, and adding one is a form change beyond the step.
- The viewing, valuation and booking pages stay as they were: form pages are kept still.

## Where is the motion?
- `$fx`, `$rise`, `$fade_in` in `parts.php`: the hero's words rise on load and the pin fades in after; section headings fade on view, card rows rise one after another (agents, services, values, area agents, the guide), the list panel and the listing's photos fade in on load, the facts rise (stagger 60).

## What ships in User Styles?
- `pg_design_template_user_styles(array('locations-map', 'realestate-search', 'realestate-facts', 'realestate-areas'), …)`; the `pre-hero` rule was removed with its section.

## What was opened on the sandbox?
- `design_preview.php` with home, neighbourhoods, the five area pages, buy, rent, listings, agents, services, about, guide, faq, viewing, valuation in nordic, clay-sky, ocean × modern-sharp, layered × light, dark at 1440 and 390 px (408 loads), reduced motion: no text under its `pg_contrast.js` minimum, no sideways scroll, no PHP message or script error. No colour stayed the same across palettes but the rating stars, no corner across looks but badges.
- `listing` cannot be drawn by the preview (404).

## Which test covers it?
- `test_realestate_assembly_pages_on_the_realestate_blocks` in `tests/design_template_realestate_assembly_test.php`.

Related: docs/memory/designer/design-template-realestate.md, docs/memory/designer/designer-blocks-realestate.md
