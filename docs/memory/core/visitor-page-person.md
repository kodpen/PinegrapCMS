---
name: visitor-page-person
description: A visitor's page sends its work only as the member it was opened by - favourite hearts (pg_wishlist.js), "Mark as done" (pg_course.js), a Data table on a site page (pg_data.js); the keyed digest
---

## What is the rule?
- A visitor's page sends its work only as the member it was opened by. With another member signed in, `wishlist.php`, `course_action.php` and `data_rows.php` answer `person` (403) with one sentence, and what was typed stays. The panel's twin: `workspace/workspace-stale-token-renewal.md`.

## How does the page know its member?
- `pg_page_person()` (`request_scheme.php`): a keyed digest of the account, never its number. It comes with the script's first answer as the page loads and stays in the script's memory: not in the HTML (so no kept page carries one), storage, a cookie or an address. `pg_page_person_other()` compares it.
- The hearts and the course ask as they load and send it in the header `X-Page-Person`; `pg_data.js` sends it with `start`, and asks `who` when the page starts no table as it loads.
- A page opened signed out has none and goes on as before; so does one whose member signed out meanwhile.
- Brought back from the browser's history with another member signed in, the page still shows the first one: all three scripts load it again.

## Why not the forms of kept pages?
- `pg_form_values.js` runs only on pages drawn for nobody signed in: there is no member to keep.

Test: `tests/visitor_page_person_test.php`.
