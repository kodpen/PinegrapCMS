---
name: visitors-search-experience-cards
description: How the Search tab (Google Search, Pages and Google, Site Search, AI Visibility) and the Experience tab (Clicks and scroll, Page Speed) of the Visitors screen are put together from cards
module: visitor_insights
---

## How are the sections of the Search and Experience tabs drawn?
- With the cards of the other tabs ([[visitors-tab-cards]]): figure cards, a chart card, bars cards and table cards, never a card inside a card (#23707). Before, each was one frame of tiles, small headings and lists.

## When is a section's name shown over its cards?
- When its cards need its word or its filters rule all of them (`pg_visitors_cards()` with `$end`): Google Search ("Search Console" at its end), Site Search, AI Visibility, Page Speed (both filters), a page's own view in Clicks and scroll (the device filter).
- A section that is one card is named by that card: Pages and Google (the "Sort by" switch in its head), the Clicks list (the device filter in its head), and every section with nothing to show. Page Speed with nothing measured keeps its name and filters over a card without a title.

## Which card holds what?
- Google Search: four figures, the dates as a line, the clicks and impressions chart with its legend in the head, two pairs of tables, the note on anonymous searches. Not linked: one card with a line and "Set up Search Console".
- Pages and Google: one table card; which days it covers, or why the Google columns are missing, is a line in its foot.
- Site Search: five figures, then "Most searched terms" beside "Searches without results", whose pin sits in the last column.
- AI Visibility: figures, "Fetches by day", AI bots beside "Most-read pages per bot", visits from assistants, unfetched pages.
- Clicks and scroll: the list with a hint line over it; a page's view has three figures, the elements beside the scroll depth, then where visitors get stuck.
- Page Speed: four figures (three in their tone), "Trend", "Slowest pages".

## Which rules came from looking at it?
- Two tables of four or five figures stand side by side only from 1200 px (`.pg-visitors-pair.is-figures`): at 1024 px the last column was cut off.
- A table's name column keeps 9rem on every width and the frame scrolls: at 768 px "Pages and Google" broke its names after three letters.
- Bars without a share keep no empty column for it; three figures fill the row (`.is-3`).
- A list with one short name and one long cell has the class `is-last-wide`, so its pages stand on one line.

## What must stay true when the look changes?
- The same queries, figures and links: 18 states (periods, comparing off, empty, unlinked, clicks off, a page's view, late parts) were compared before and after, with the same number of queries.

Related: docs/memory/ui/visitors-tab-cards.md, docs/memory/ui/visitors-tabs.md
