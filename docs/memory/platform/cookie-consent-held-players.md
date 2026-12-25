---
name: cookie-consent-held-players
description: "Hold video players until consent": YouTube and Vimeo players wait with a "Play the video" box; the notice works on the finished page, so tags in regions and ads are held (#18901, #18921)
module: consent_players, consent
---

## Which players wait by themselves?
- With the notice on and the `config_text` row `cookie_consent_players` = 1: every `<iframe>` whose `src` host is YouTube (no-cookie too; marketing) or Vimeo (its `vuid` measures views: analytics), wherever it came from, while its category is not allowed. Rule: `workflow/decisions-made-product-319.md`.
- A new service is a row in `pg_consent_player_services()`, its purpose text in `pg_consent_catalogue()` and its box texts, all in `pg_consent_ui_keys()`.
- An iframe its author marked waits by that mark, with no box (`cookie-consent-marked-players.md`).

## What stands in its place?
- The frame itself, `src` kept as `data-pg-src`, `sandbox` as `data-pg-sandbox`, and a `srcdoc` of ours (`pg_consent_player_box()`). Drawn inside the frame, so it has the player's size in any design, and its media queries are the player's.
- `pg_consent.js` shows the button; without scripts the box has a link to the video's page. The press loads that one player with `autoplay=1`, writes no cookie and no log row, and puts the focus on it.
- The frame leaves the page for a moment while its address comes back: changed in place, the box stayed in the browser's history and Back closed the video.
- Boxes that open later (lazy, a closed tab, a list added to the page) are met by a `load` listener on the way down.
- A background player (`background=1`, or autoplay, muted, no controls) shows nothing.

## Why is the notice drawn at the end of the page?
- `pg_consent_inject()` only keeps its place (`pg_consent_marker()`, random each request) and prints the Consent Mode default. `pg_consent_finish()`, the last call of `get_page_content()`, holds, lists and draws. Page regions, common regions, ads and System regions are filled in between: a marked script there ran before any answer (#18921).
- `pg_consent_walk()` reads the tags: nothing in a comment, a script's text, `<template>`, `<noscript>`, `<textarea>`, `<title>` or `<style>` is touched; holding twice changes nothing.

## What about the full-page cache?
- A page is stored and served only without a `pg_consent` cookie, so a stored page is always the held one. One that still reaches a visitor who allowed the category starts its players from the stored answer.

## What is not covered?
- A page that returns early from `get_page_content()` (line 816, before the notice) has no notice.
- What `get_page.php` adds after it (toolbar, course notice, beacons), and HTML a script fetches on its own and puts in the page.
- A player a site's script builds, `data-src` lazy loaders, `<object>` and `<embed>`, a player inside another frame's `srcdoc`, one in `<noscript>`.

Tests: `tests/consent_players_test.php`. Related: docs/memory/platform/cookie-consent-notice.md, docs/memory/workflow/decisions-made-schema-90.md
