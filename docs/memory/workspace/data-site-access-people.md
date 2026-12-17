---
name: data-site-access-people
description: The people given with a Data table's site access action: kept only at Named people, dropped at other levels, and the two sentences of a refused people value (#16079)
module: data_site
---

## What happens to the people given with an action?
- Only an action at Named people (1) keeps people: `pg_data_site_form_read()` and `pg_data_site_api_input()` drop them at 0, 2 and 3, whatever their shape, so they are neither refused nor stored. The API still answers every action under `people`, `[]` where none are named (`pg_data_site_api_present()`).
- A refused people value (422 `people.<action>`): `pg_data_site_problem_text($problems, $people)` says "Name at most 200 people for each action." only for a list longer than that; a string, a number, an object or an id that is no account gets "The people of this action are not a list of accounts." Before the people checks fix every one got the too-many sentence.

Related: docs/memory/workspace/data-site-access.md
