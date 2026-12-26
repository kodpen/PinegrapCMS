---
name: decisions-made-product-365
description: Decisions made, product part 365 (2026-12-25, architect): a bounced cheque, a submission for a customer by the API, a figure on a bound text, Create Order, the confirm link in a welcome page
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-364.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## Does a bounced cheque's row get a receipt number? (architect, 2026-12-25, #20584)
- No. Only a receipt takes a number from the series (`decisions-made-schema-115.md`); the row a bounced cheque writes back is no document.

## Can a form submission be tied to a customer from outside the panel? (architect, 2026-12-25, #20567)
- Yes: an optional `contact_id` on `POST /forms/{id}/submissions`, the MCP tool and an assistant's proposal, through the same writer and under the same rule as the panel's box "For the customer".
- It never creates a contact. A contact the caller has no right to is answered as not found. The import and the Studio stay as they are.

## How is a number field of a record printed in a page of another language? (architect, 2026-12-25, #20586)
- As stored, as today: a year or a lot number must not become 2,026. A bound text in the designer gets the choice "Figure": as stored (the default) or with the page language's marks through `pg_number_separators()`.
- The decimals are kept as stored, never rounded. No column; a running site does not change.

## What does Create Order do with a product that requires another? (architect, 2026-12-25, #20598)
- It adds the required product's line by the site's own rule (a bottle's or a keg's deposit), names it as added for that reason, and the person may take it off; the order's history says both.
- An order sent through the API is left as sent, and the API's description says so.

## Which service does the Coworking template drop? (architect, 2026-12-25, #20593)
- The sample service "Day desk" and the Bookings sentence about it: one person took every sample service, so one day desk closed the rooms for the day. The template's version goes up; an installed site keeps what it has.
- A service that needs no staff member once it has a room is a step of the plan `booking-resources`, not of the template.

## Where does a new member get the "Confirm my address" link? (architect, 2026-12-25, #20488)
- The link is never added to a designed welcome page at sending or by an upgrade step: a page somebody designed goes out as designed.
- The shipped templates' welcome pages get it under the sign-in button, shown on `can_confirm_address`, in one PR for all templates.
- On a running site the Account E-mail widget's panel in the designer says in one line that the welcome page does not show the link yet, with a button that adds the starter layout's link and its condition. It is an editor change: undone with undo, saved with the page.
- One function answers "the layout carries the link"; the line and the sender's secret flag ask it.

## What may the 3D client assume of the drawing service's answers? (architect, 2026-12-25, #20606)
- Nothing that was not confirmed: any 422 is a fault whose code is logged, and a 200 or 202 to `/delete` is a yes to the stop, whatever field carries `gone` or `stopping`.

Related: docs/memory/workflow/decisions-made-schema-116.md, docs/memory/designer/account-email-pages.md
