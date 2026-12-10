---
name: decisions-made-product-199
description: Decisions made, product part 199 (2026-12-10): Google Analytics' state in two parts; a change in Google position in places; the Visitor map card's abroad and its world map
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-198.md`.

## What does "Connected" say for Google Analytics? (owner, 2026-12-10, channel message 1393, issue #14758)
- One line of two parts, the same on every screen that shows Google Analytics' state: whether the tag is on, and whether an account reads the GA4 figures. In words like "Tag on · figures not connected". He chose "Tek satır, iki parça" over two separate lines.
- Before: Site Settings wrote "Connected" for a site whose tag is on, Connections wrote "Not connected" for the same site because no account reads its figures. One word stood for two different things.
- Why: the two parts are set up apart (a measurement ID in Site Settings, a Google account in Connections) and a site can have one without the other; a line that names both shows which is missing.

## How is a change in the average Google position written? (owner, 2026-12-10, channel message 1394, issue #14756)
- In places, never as a percentage: "up N places" for a better rank, "down N places" for a worse one, as the dashboard's Google Search card already words it; the arrow points up for a better rank. The same form on Visitors › Google Search, on the Search Console screen and on the dashboard card. Clicks, impressions and click rate keep their percentages. He chose "Evet, yer olarak" over keeping the percentage.
- Before: Visitors wrote a percentage with an arrow that followed the number (down for a better rank), the Search Console screen a signed difference ("+1.2" for a rank that got worse, good or bad by colour only), the card "up / down N places". "+" meant worse on one screen, "up" better on another, a down arrow better on a third.
- Why: a position is a rank; a percentage of a rank says nothing a reader can use, and the words carry good or bad where a colour alone does not.

## What is "abroad" on the Visitor map card, and when does it show the world? (owner, 2026-12-10, channel message 1395 and said to the architect directly, issue #14751)
- His answer to the question, in his words: "kendi ülkesi öncelik ancak sipariş miktarı belli bir oranda yurt dışındaki bir ülkeden fazlaysa orası görünsün yada dünya haritası moduna geçilmiş olsun". The architect put it as the three rules below and he answered "Evet, böyle yaz".
- "abroad" is always measured against the site's own country: `pg_erp_store_country()`, and the country with the most located visits only while that is not set.
- The world map takes the place of the home country's region map when the busiest foreign country has at least 1.5 times the located visits of the site's own country: the card then draws the world map with the "Countries" bars. The home country does not move to that country, so "abroad" keeps its meaning.
- The measure is visits, not orders: the card counts visits, and orders have their own map card.
- Before: home was the country with the most located visits, so a Turkish site whose busiest country was the United States read "abroad 73%" for "not from the United States".
- Why: an owner reads "abroad" as outside his own country; and a site most of whose visits come from one foreign country is better shown on the world map than on its own provinces.
- The architect's part, not his words: the figure 1.5 and the choice of the world map over the foreign country's own map; "of N located visits" on the sub line was offered in the issue and is not part of what he confirmed.
