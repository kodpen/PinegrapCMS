---
name: decisions-made-product-303
description: Decisions made, product part 303 (2026-12-23): a renamed product's old address stays 404, a copied product starts as its original; Bookings texts, "Answered", tickets of a short date
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-302.md`.

## Does the old address of a renamed product or product group keep working? (owner, 2026-12-23, agent channel poll 375, message 5682)
- Owner (2026-12-23): "404 kalsın, uyarı yazsın". Not chosen: a table of earlier names answering 301, as posts and categories have (`decisions-made-schema-52.md`).
- The old address stays 404: no table, no 301, no schema. A help line under the Address Name box on Edit Product and Edit Product Group says that changing it breaks the links already out. It never blocks the save and is not on the new-record screens.
- Closed: a table of earlier names for products is not proposed again.

## How does a copied product start? (owner, 2026-12-23, agent channel poll 374, message 5676)
- Owner (2026-12-23): "Bugünkü gibi". Not chosen: not published and stock 0.
- A copy starts in its original's state and with its stock count, on Duplicate, Duplicate Products and Duplicate Product Group. A product shown twice and stock nobody counted are accepted for shops that copy variants and sell them at once (#6524, `decisions-made-product-26.md`).
- Closed: not raised again as a hunt finding. A copy's GTIN starts blank, as `decisions-made-product-297.md` says.

## Do Site Settings › Bookings keep "Heading" and "Introduction"? (architect, 2026-12-23, issue #18637)
- No. The two boxes are removed: `booking_texts` keys `title` and `intro` were saved and read nowhere. The same ground as the Price step setting (`decisions-made-product-299.md`).
- Stored values are no longer read and drop at the pane's next save; no upgrade step. A write through the API that sends them is not refused, they are ignored.
- Not chosen: drawing them in the widget, which would publish texts nobody had seen on running sites.

## When is a form submission "Answered" once the visitor writes again? (architect, 2026-12-23)
- A submission is answered while the newest published comment of its thread is by an account other than the submitter. A later post of the submitter or of a guest in its conversation on the site makes it not answered again; a new reply answers it.
- The ground is the owner's poll 266 (`decisions-made-product-123.md`): the dashboard's "Reply" opens what is not answered.
- One place, `pg_form_answered_sql()`: the pill, the "Not answered" toggle, the dashboard's Reply row and the API's `answered` change together. Unread is another state and is not touched. No schema.

## How many tickets does a line get when fewer places were free than asked? (architect, 2026-12-23)
- As many as were asked. The order completes as submitted (poll 172, `decisions-made-product-292.md`), so a line that asked 3 places and took 1 keeps 3 tickets.
- The order screen's line that names places asked and places taken names the tickets issued too, so staff sees it without the notification. Cutting tickets to the places taken would be a new question for the owner.

Related: docs/memory/ui/booking-settings.md, docs/memory/data/form-reply-helpers.md
