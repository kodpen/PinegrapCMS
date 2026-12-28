---
name: place-list-cards
description: What a card of the Map of places block shows (hours by line, a link per phone number), its samples out of the published page, a refused list, where the map goes after "Near me" (#19083)
module: place_list
---

## Where do the block's sample cards go?
- `pg_place_list_inject()` takes every `data-pg-map-sample` element out of the published HTML (`pg_place_list_drop_samples()`). The designer's canvas and Preview keep them.
- Before, only the script removed them: a search engine, the site search and a visitor whose list failed to load were shown a sample's address, also after that place had moved.

## What does a visitor see when the list does not come?
- "The places could not be loaded.", for a lost connection and for an answer that is not `ok` (429, 403). Before, a refusal read "No places to show yet."

## How are hours and phone drawn?
- Hours keep their lines (`white-space: pre-line`): a text area with a line per day.
- The phone field is shown as typed with a link per number (`phoneParts()` in `pg_map.js`): two numbers divided by `/`, `,`, `;` or a line are two links, a piece under five digits none, an extension after a word is not dialled, and `(0)` after a country code is left out. Before, all digits went into one link that called nobody.
- On a right-to-left page a number keeps its order (`dir="ltr"` on its link) and a distance its unit behind it (`dir="auto"`); before #20993 they read "00 00 000 555 1+" and "km 9.8".

## Where does the map go after "Near me" or a found address?
- It fits that point and the nearest place the list shows (`nearBounds()`); without one it is centred on the point. Before, it was always centred on the point, and a visitor far from every branch saw no marker.

Tests: `tests/three_branches_hunt_test.php`.

Related: docs/memory/platform/place-list.md, docs/memory/platform/place-list-near.md
