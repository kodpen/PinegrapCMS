---
name: cookie-consent-marked-players
description: A video player (iframe) the site marks data-pg-consent waits for the cookie notice: how it is held, listed and started, what stands in its place, what is not held
module: consent
---

## How does a site hold a video player (YouTube, Vimeo) until the visitor agrees?
- It marks the player's own tag: `<iframe data-pg-consent="marketing" data-pg-consent-name="YouTube" src="…">` (or `analytics`). `pg_consent_hold_marked()` (`includes/fn/consent.php`) holds it while the notice is on; the site rewrites nothing else.
- Before (PR #18911) only `<script>` tags were read: a marked player loaded before any answer and after "Reject all", and the notice did not list it.
- Privacy settings, "Your own scripts", says how to mark one.

## What does a held player look like in the page?
- The same tag with `src` as `data-pg-src` and `srcdoc` as `data-pg-srcdoc`; everything else (`allow`, `title`, sizes, `loading`, `class`) stays. Without both the browser loads an empty document: no request, no cookie.
- The tag stays an `<iframe>`, so its box keeps its place and size and the page does not jump. The box is empty; no text or button is drawn in it.
- `pg_consent_hold_player($tag, $category)` does it for one start tag, marked or not (it adds the mark); `pg_consent_hold_marked()` only picks the marked ones. Any other rule about which players wait calls the same function.
- An author may write `data-pg-src` by hand; a `src` beside it is dropped, or it would load.
- Attributes are read one by one, quoted values whole: a `srcdoc` holds `>` and a `title` may hold "src=".

## How is it listed and started?
- `pg_consent_page_services()` lists it as it lists a script: by category and name, not from an HTML comment, category in any case, unquoted values too.
- `start()` in `pg_consent.js` gives the address back on the same element (a script is re-created, a player is not: a script of the page may hold a reference to it). `srcdoc` goes back before `src`, since a frame with both shows `srcdoc` and must not ask for `src`.
- A withdrawal reloads the page, as for a script, and the player waits again. The player's cookies on its own domain cannot be deleted from the site.

## What is not held?
- A player nobody marked: holding known players by themselves is a job of its own (issue #18901). The starter designs' players are not marked.
- A page with the notice off, a crawler's page and a page built for an e-mail: `pg_consent_inject()` returns before anything is held.

- A player (or script) in a page region, a common region, an ad or a System region: `get_page_content()` fills those in after `pg_consent_inject()`, so nothing in them is held or listed (issue #18921). A mark in the page's layout works.

## Where are the tests?
- `tests/consent_test.php` (`test_consent_holds_marked_players_written_to_load`, `test_consent_holds_one_player_for_a_category`, `test_consent_leaves_unmarked_players_as_they_are`, `test_consent_page_services_lists_marked_players`), `tests/consent_js_revoke_test.php` (`test_consent_js_starts_a_held_player_in_place`).

Related: docs/memory/platform/cookie-consent-new-cookies.md, docs/memory/platform/cookie-consent-notice.md
