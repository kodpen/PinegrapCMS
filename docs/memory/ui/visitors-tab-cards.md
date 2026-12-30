---
name: visitors-tab-cards
description: How the Visitors and Conversions tabs of the Visitors screen are put together from the report screen's parts: which card each section draws, its head, its bars and tables, on a phone
---

## How are the sections of the Visitors and Conversions tabs drawn?
- With the Overview's own parts (`visitors-tabs.md`): figure cards, a chart card, bars cards and table cards, never a card inside a card. The helpers are in `includes/visitors/cards.php`, which reuses `overview.php`; the styles are the one block "The Visitors and Conversions tabs" of `pg_visitors.src.css`.
- The other tabs still draw `pg_visitors_section()` (one frame, `visitors-screen-look.md`).

## Which helper draws what?
- `pg_visitors_cards($name, $title, $cards)`: the section with its anchor. Its name is a heading for a screen reader alone, so there is no second title row; each card names itself. An empty section is one card with the section's name and `pg_visitors_empty()`.
- `pg_visitors_overview_figures()`: the figure cards. `lower` = a fall is the good news, `under` = a line under the change (visits that saw no page, what a rate is of), `note` = text in the change's place. 5 figures stand in one row, 6 in two rows of three; under 992 px two to a row, a lone last one across.
- `pg_visitors_overview_traffic($period, $series, $previous, $own)`: the chart card with its measure switch (Visits, Page views), each against its earlier period; the Traffic section adds its tooltip notes through `$own`.
- `pg_visitors_card($title, $body, $note)` with `pg_visitors_card_bars(pg_visitors_card_bar_rows($rows))`: bars against the largest row, figure and share in columns of their own.
- `pg_visitors_card_table($title, $headings, $rows, $opts)`: `pg_visitors_table()` with `report`, which draws `.pg-report-table`, the first column as `th scope="row"`, "Show all (n)" in the frame's foot.

## Which section draws what?
- Traffic: four figures, the chart card. Sources: the channel table with a meter in the share column, the lists as table cards three to a row, the campaign lists behind "Campaigns and codes".
- Places and Devices: Countries and Cities, then Devices and First and return visits, a bars card each. The bars of the last two are shares of the whole, not of the largest.
- Conversions: six figures, the chart (forms and completed orders on one axis) beside the order funnel. With commerce off one figure and the forms chart.
- Recovered carts: five figures, "What weakens recovery" as an attention card, the funnel beside the channel table, the message table.

## What about narrow screens?
- A long name wraps, in a table and (under 576 px) in a bars card; nothing is cut that a touch cannot read. The meter is left out under 576 px. A wide table scrolls inside its card, its first column kept in place.
