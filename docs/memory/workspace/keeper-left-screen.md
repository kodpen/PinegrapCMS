---
name: keeper-left-screen
description: "Removed keeper" on the Site keeper's screen (site_keeper_left.php): where the card stands, what a fold shows, "Download" as text through the panel action, when "Keep the notebook" is offered
---

## Where does it stand?
- Under whatever the screen shows, but for the set-up's steps: the empty state, a keeper at work, a site where the keeper is not offered or not open. A fold for each keeper removed in the last 30 days; without one there is no card.
- It has its own root (`data-ws-keeper-left`) and its own part of the script, as the empty state has no other.

## What does a fold show?
- Read as it opens (`ws_site_keeper_left`): who set it up, allowed and removed it, until when it is kept, its duties with their rights, the history, the notebook and the run log, 20 runs at once.
- In the history `ws_keeper_removed()` gives one sentence for both sides, which says what came; the card says of the other side "Taken away: …" or "A duty was taken away".

## How is the file handed over?
- `ws_site_keeper_left_file` answers name and text, and the script makes the file of them: so it goes through the token like every other act, and no address gives the file. Beside "Download" stands what it leaves out.

## When is "Keep the notebook" offered?
- While a keeper is set up, for the one removed last, and as long as its notebook has lines that were not taken. What it does stands beside it: the page of a duty that was not taken over goes within a week. The set-up offers those duties with their old keys (`keeper-setup-screen.md`).

Tests: `tests/site_keeper_left_test.php`.

Related: docs/memory/workspace/site-keeper-removed.md, docs/memory/workspace/keeper-kept-screen.md
