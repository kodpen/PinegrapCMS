---
name: user-docs-help-anchors
description: Help anchors of get_help_url.php on pinegrap.com: commerce-cont#markets to write, where the Artifact Canvas anchors are used, two rows corrected, how to recheck
---

## What is a missing help anchor?
- A panel screen's help button opens `page#anchor` on pinegrap.com (`get_help_url.php`, `ui/panel-help-links.md`). Where the page has no element with that id, the reader lands on the top of the page. Such a row is allowed: it names a section still to be written.
- 25 of the table's `page#anchor` addresses were missing on the live pages on 2026-11-10, in English and under `/tr/` alike. `/installation` and `/chat` have no row.

## Which sections are still to write?
- `commerce-cont#markets`: the Markets screen (`view_markets.php`, 11.0.286), new and not written yet.
- Before it, none since 2026-11-23: the 27 missing anchors (the 25 of 2026-11-10 plus `calendars#ticket-check-in` and `erp#profitability`) were written in the 2026.11.0 round (`plans/user-docs-2026-11.md`), each section under its anchor.

## Which anchors wait for a row?
- `/artifact-canvas` has no row and needs none: the canvas is an overlay, and the Help button of its own top bar opens the section of the open tool (`ui/image-editor-help.md`). The docs keep its ids.
- `system#software-update-license` describes the licence card of the account menu ("Pinegrap AI today", "Advisor today", the campaign lines). The card has no help link, so nothing opens it; a link added there one day goes to it.

## Which rows point beside a section that exists?
- None now. Until #8551 two help buttons opened the top of their page although the section was written.
- Connected accounts (`connections`) opens `site-settings#connected-accounts`: the section is on the Site Settings page. The row named `api#connected-accounts` before, an id the API page does not have.
- Calendar subscription (`workspace_calendar_feed`) opens `workspace#work-calendar-subscription`, a part of the Work Calendar section. The row named `workspace#calendar-subscription` before.
- "Skip or change for a product" (`edit_subscriptions`) opens its own section, `commerce#subscriptions-bulk`. The row named the list's, `commerce#subscriptions`, before.
- `tests/help_url_test.php` pins these addresses. A site on the released 2026.4.10 still has the old Connected accounts row: its help button opens the top of `/api` until the site is updated.

## How is the list made again?
- Only on the owner's machine, signed out: load every page the table names, in English and under `/tr/` (a plain GET such as `curl` is enough), collect each element's `id`, and compare with the table's anchors.
- A feature of the open version gets its row with its screen (`tests/help_url_test.php`); its section is written in the next documentation round.
