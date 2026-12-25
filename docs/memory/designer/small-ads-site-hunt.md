---
name: small-ads-site-hunt
description: Bug hunt of a town's small ads site where visitors write, pay for, change and end the ads themselves (2026-12-25): what was fixed, what read clean, what was left
module: collections
---

## Which story was walked?
- On a sandbox (Turkish site, 390 and 1440 px): a designed form "Place an ad" with number, map point and five photo fields, a second form with a fee for dealers, staff approval in an office use only Status, an Ends date, public lists with address filters, a map, the ad's page, an enquiry and a report form, a classic form item view page as the writer's edit page, then 3,000 ads.

## What was fixed?
- A writer who deleted an ad of theirs from a designed "My ads" list was sent to the panel's Submitted Forms and read "Access denied", though the ad was gone: a designed list's links carry no `send_to`. Now they come back to that list with the notice (`core/form-item-view-edit-access.md`).
- A reference, product or page field offers the 500 most recent, and the save took that list for all there is. On Edit Submitted Form an older stored record was drawn as an empty choice, so a required field refused every save and an optional one was emptied; a text box with an older code was refused too. Now an older one is asked for by itself, by the import's rule, and a stored one stays drawn with its title (`designer/collection-inputs.md`).

## What read clean?
- A title in capitals with an emoji, a price of 0, filters by category, town and price: the list, its count, the feed with the same filters, the map, the head tags, the share picture.
- A price and a first photo changed by the writer: page, list and share picture follow at once, the old photo's address leads to the new one, an old address name to the new name.
- Sold, past its Ends day, taken off by staff: the ad leaves lists, map, feed, sitemap and search at the next request, also with the page cache on; its page and old names answer 404 and its photos ask for a sign-in.
- An ad sent back: its writer reads the reason, corrects it; office use only fields are neither drawn nor written.
- 3,000 ads: lists, filters, page 200 and the feed under 0.1 s, the panel's list 0.6 s, a month's CSV of 1,060 records 0.2 s, a full search index run 22 s.

## What is an address filter named "from"?
- A reserved name: the filter is left out and the list shows everything (`form-list-url-filters.md`). `min` and `max` work.

## What was left?
- The external API's update and a Record rows field still hold a reference to the 500 most recent (`api_form_kind_answers()`, `pg_coll_rows_check_row()`).
- A change by the writer is on the site at once; nothing holds it for staff.

Tests: `tests/small_ads_site_hunt_test.php`.

Related: docs/memory/designer/listing-until-sold-hunt.md, docs/memory/designer/photo-contest-hunt.md, docs/memory/designer/collection-inputs.md
