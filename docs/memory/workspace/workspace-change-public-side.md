---
name: workspace-change-public-side
description: What a reader who may not open a record is told of a change on it when every visitor reads the record: a product on sale (name, price), an event on a public calendar
module: site_records
---

## Who is told the public side?
- A reader who may not open the record in the panel is still a visitor of the site. Where the full answer is no (`ws_change_decision_named()`, `ws_change_sees()`) and the record stands on the site for every visitor, a decision and a card say what the site shows of it and nothing more (architect, 2026-12-26). The person who asked and the managers read all.
- A channel with a guest gets it in the decision's text, as pages and files do. A guest is still given no change cards.

## Which records have one?
- A product: on sale, and listed by sitemap.xml's own rule: in an enabled group that a listed catalog page shows, while the shop is on. One reached only as a choice of a "select" group has no address of its own there and is not told.
- A calendar event: published, on a listed calendar page and answered by its event page, while Calendars is on.
- The rule stands once, in `includes/fn/site_records.php`; `get_sitemap_info.php` lists with it and the Workspace asks it of the records at hand. Never write a second one.
- A contact, an ERP record, a campaign and the like have none: their right alone decides.

## What is told?
- A product: its name and its price ("Price: 10.00 to 12.00"). Stock, cost, notes, the SKU and every other field stay "which fields changed".
- The price only where a visitor reads that same number: not of a donation, not while markets are on or an offer changes it, and only where a page it opens on prints it without a condition (a page with a custom layout may hide it). Else "Price" alone, no figure.
- An event: its name, and of its place and times what its event page prints.

## Before or after the change?
- Both: what was not on the site is not told because it is now, nor the other way round. A deleted record is asked before the write, a new one after.

## What does a card of the same change say?
- What the decision said: `ws_change_site_keep()` keeps the facts in the change's `snapshot` (key `site`), merged beside what an Undo keeps there, so an applied card asks nothing of the catalog and goes on telling what was public when it was applied; `ws_change_cards_told()` puts them on the card.
- Kind alone: a proposal still waiting (its value is not on the site), a bulk create, a change applied before facts were kept, and one that puts the record on or off the site.

## What if the look at the site fails?
- The change is applied all the same and tells the kind alone.

## Many records at once?
- Told only when every record of the change has the public side, in the same number of queries for 1 and 1,000 records; the first five are written out.

## Which writes ask it?
- `ws_change_apply()`, bulk (`ws_bulk_start()` / `ws_bulk_finish()`), quick edit and create, and Undo (`ws_agent_change_undo()`): `ws_change_site_before()` ahead of the write, `ws_change_site_after()` behind it. A scheduled change and a job's steps do not yet and tell the kind alone.

Related: channel-readers-open-record.md, workspace-change-readers.md, docs/memory/visitors/sitemap-listed-pages.md
