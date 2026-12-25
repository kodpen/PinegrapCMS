---
name: decisions-made-product-319
description: Decisions made, product part 319 (2026-12-23): with the switch "Hold video players until consent" known players wait for the visitor's answer to the cookie notice; on for new sites
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-318.md`.

## Do video players wait for the visitor's answer to the cookie notice? (owner, 2026-12-23, agent channel poll 397, message 6242)
- Why asked: the notice held scripts, but a YouTube or Vimeo player on a page loaded, and set its cookies, before the visitor had answered (#18901).
- Owner (2026-12-23): "Ayar eklensin, yeni sitelerde açık".
- A switch "Hold video players until consent" beside the cookie notice's settings. A new installation starts with it on. A running site keeps it off until its operator turns it on; its card says that players load before the answer while it is off.
- What keeps it, a `config_text` row: `decisions-made-schema-90.md`. How it works: `platform/cookie-consent-held-players.md`.

## What are the architect's settlings, not his words?
- Known services: YouTube, its no-cookie address too, and Vimeo. Each is an entry of the consent catalogue with its category, listed in Settings.
- A held player is a box of the player's size with "Play the video". The press loads that one player: it stores nothing, grants no category and writes no row to the consent log. Once the visitor has allowed the category every player loads as before.
- A background player, one with no controls, gets no box: it stays out until the category is allowed.
- Nothing is held where the notice is not drawn.
- Apart from the switch: an `iframe` a designer marked with `data-pg-consent` is held by its category, listed with the scripts and started when the category is allowed (architect, #18901).

Related: docs/memory/workflow/decisions-made-schema-90.md, docs/memory/platform/README.md
