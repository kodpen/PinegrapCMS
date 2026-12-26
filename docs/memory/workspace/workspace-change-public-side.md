---
name: workspace-change-public-side
description: What a reader who may not open a record is told of a change on it when every visitor reads the record: a product on sale (name, price), an event on a public calendar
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
- The price only where a visitor reads that same number: not of a donation, not while markets are on or an offer changes it for everybody, and only where the product's page prints a price without a condition. Else the name alone.
- An event: its name, and of its place and times what its event page prints.

## Before or after the change?
- Both: what was not on the site is not told because it is now, nor the other way round. A deleted record is asked before the write, a new one after.

## What does a card of the same change say?
- What the decision said: the facts are kept with the change when it is applied, so a card asks nothing of the catalog and says no more later. A change applied before they were kept, and a proposal still waiting, whose values are not on the site, stay kind alone.

## Many records at once?
- Told only when every record of the change has the public side, in the same number of queries for 1 and 1,000 records.

Related: channel-readers-open-record.md, workspace-change-readers.md, docs/memory/visitors/sitemap-listed-pages.md
