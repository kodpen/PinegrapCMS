---
name: application-lists-paged
description: A programme's Entries and Decisions tabs draw one page of 100 entries from the server, with a search, counts of all entries and "Tick all on this page"; before, 20,000 entries were one page of 30 MB
module: application_lists
---

## How do the Entries and Decisions tabs list thousands of entries?
- One page of 100 entries, drawn on the server; the category or filter, the search and the page are in the address (`&category=…&query=…&page=2`), and a save goes back to them. It is the way of Edit Featured & New Items (`ui/featured-new-items-paged.md`), not the list table driver: the rows hold form fields and their order is the list's meaning (`ui/list-and-table-screens.md`).
- The ranking itself is still worked out over the whole round: its order uses four decimals, the store keeps two. `pg_application_scores_refresh()` streams the reviews and writes changed scores 500 entries a statement; 20,000 entries with 60,000 reviews open within 128 MB.
- Before, every entry was drawn, and a Decisions save of a long list passed `max_input_vars`, so choices were lost.

## What is counted over all entries, and what over the page?
- The counts on the tabs, the categories and the filters, the ranks and the "Cut-off" row are those of all entries, whatever the page or the search. A found entry keeps its rank in the category.
- The search takes the entry's code (every word, any case) or its number (`#123`), within the category or filter chosen.
- "Tick all on this page" ticks the rows drawn and no others; Accept, Reject and Waitlist act on ticked rows only. Leaving the page with ticks or changed decisions asks first.
