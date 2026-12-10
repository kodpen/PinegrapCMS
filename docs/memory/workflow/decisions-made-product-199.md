---
name: decisions-made-product-199
description: Decisions made, product part 199 (2026-12-10): Google Analytics' state is one line of two parts (tag, figures); a change in the average Google position is written in places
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

## What is still open?
- Issue #14751, what "abroad" is measured against on the Visitor map card (the site's own country or the busiest one): asked in channel message 1395, not answered. The card stays as it is until he answers.
