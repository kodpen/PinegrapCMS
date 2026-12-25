---
name: api-customers-phone
description: GET /customers?phone= finds a customer by a phone number in any spelling: which columns, what is refused, whose customers, the + of a query string, the MCP tool
module: contact_phone_search
---

## How does an application find a customer by phone?
- `GET /customers?phone=` (#20408): `pg_contact_phone_search_sql()`, the condition of the panel's and the Workspace's search boxes, over mobile, business and home phone. `+44 20 7946 0958` finds `020 7946 0958` and the other way round (`ui/phone-search-places.md`).
- Before, `search` looked at name, e-mail address and member number alone, and still does.
- The answer's `phone` is the first filled number, mobile first, so the number found may be another one of the customer's.

## What is refused?
- Fewer than seven digits, or a text that is no phone number: 422 `validation_failed` on `phone`. An empty list would read as "no such customer".
- A `+` that was not encoded arrives as a space: `api_phone_from_query()` (`includes/api/router.php`) turns one space before the first digit back, before the router trims the text.

## Whose customers does it find?
- The scope is `customers:read`, whose answers carry the phone, and the owner's row rule is joined as for every filter: an application of a user-role owner finds nobody outside the contact groups given to that account.

## And MCP?
- The tool is made from the route's row in `api_schema()`, so it takes `phone` with nothing added.

Tests: `tests/api_customers_hunt_test.php`. Related: docs/memory/ui/contact-phone-search.md, docs/memory/api/api-customers-hunt.md
