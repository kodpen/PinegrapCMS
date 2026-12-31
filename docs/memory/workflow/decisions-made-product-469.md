---
name: decisions-made-product-469
description: Decisions made, product part 469 (2026-12-29, architect): unit price on a shelf label, a design's copyright year, two API answers, the ready designs' three shop issues start now
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-468.md`.
- All of this part is the architect's, ruled on 2026-12-29 in the round that closes the open issues (`hunts-beside-work.md`), each on a coordinator's proposal. None changes the schema.

## Can a shelf label carry the price per kilo or litre? (#23392)
- Yes. The label designer gets the fields "Unit price" and "Content". The shipped shelf label draws the unit price line by itself for a product that has a content, as the product page does, and nothing for one without.
- A label a site drew itself stays as it is.

## Which year does a design's copyright line print? (#22734)
- The year of the day the page is read, on a line made from a ready design, the site kit or the sketch builder. Only pages made from then on: a saved page's text is not touched.
- "Last reviewed in …" keeps the year written in it.

## What does the API say of a customer's group and of a group on both sides of a campaign? (#23498)
- A customer's `contact_group_id` is answered. Its description may hold a private staff note, so it stays write-only, and the document says so.
- A group named in both `contact_group_ids` and `excluded_contact_group_ids` of an e-mail campaign is included as before; the dropped exclusion is named in the answer's warnings and the call is not refused.

## When do the ready designs' three shop issues start? (#22784, #22785, #22895)
- Now, in the version open when they land. On 2026-12-28 the architect had put them after 2026.11.0; that fell on 2026-12-29, as only the owner puts work after a release (`decisions-made-product-464.md`).
- They change only sites made from the designs afterwards: a variant set shown as one item on the shop lists, a product's price in a page's text drawn from the shop, sample prices in the site's currency. An update never changes a running site's list or page.
