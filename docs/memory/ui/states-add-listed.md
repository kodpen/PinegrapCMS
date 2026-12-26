---
name: states-add-listed
description: "Add the States of a Country" on All States: a running site takes a country's ready list by a press, what it says before, which zones take the states, how saved addresses are read, the API route
module: country_states_add
---

## How does a running site get a country's states?
- By a press, never by an update: All States, "Add the States of a Country" (`add_country_states.php`, `includes/fn/country_states_add.php`). The countries of the shipped files (`platform/install-region-states-data.md`) whose list the site lacks in part or whole, those a shipping zone lists first. With none left the button is not drawn.
- The list is the one a new site of the country gets (`pg_country_states_current()`: the region file's own for AU, CA, ES, IN, US). Only what is missing comes, found by code or either name (`pg_country_states_missing()`); a row of the site is never renamed.
- Before the press the screen says how many states come, that the state becomes required at the checkout (when the country had none), and what each zone does.

## What do the zones do? (`pg_country_states_zone_reach()`)
- `whole`: the zone lists the country and none of its states, so it holds the new ones; nothing is written.
- `all`: it lists every state the site had and takes the new ones too.
- `some`: it lists only some and stays as it is; the screen names it.

## How are saved addresses read?
- Not rewritten. `pg_state_is()` finds a typed state by code or either name, case and accents ignored: the address forms choose it in the list (the classic pages by `software.state_option()` in `frontend.src.js` and its hand-kept `frontend.min.js`), and `pg_zone_address_zone_ids()` prices it (before, by the code alone). A text that names none leaves the pick list empty, so the buyer picks once.

## Where else is it offered?
- API and MCP: `POST /store/countries/{id}/states` (`store:write`, dry run), answers `added`, `states`, `zones`. The Workspace assistant has no card for it yet (`ws_ai_parity_writes()`, owed).
- Edit Shipping Zone and Edit Tax Zone: one line under States with a link, when the zone lists a country with a ready list the site has nothing of; more than three are one link with their number.

## Tests?
- `tests/country_states_add_test.php`; on a sandbox through the screen and the API.

Related: docs/memory/platform/install-region-states-data.md, docs/memory/commerce/zone-whole-country.md, docs/memory/commerce/checkout-state-list.md
