---
name: site-bottom-corner
description: What stands at the bottom of a site page (cookie window, round chat button, a kiosk's Exit button, short notices) and which gives way, so that each button can be tapped (#20024)
module: consent
---

## Which gives way when the cookie window and the chat button meet?
- The chat button. While the window is open, `make_room()` (`assets/js/pg_consent.js`) sets `--pinegrap-chat-lift` on `#pg-chat-site`: the button stands 12 px above the window, follows it as it grows (Settings, "Show cookies") and comes back when it closes. Without room above it the button is hidden (`pinegrap-chat-no-room`).
- It measures; no width is written down. With a larger text size of the browser the two meet at 600 px too. Where they do not meet nothing moves.
- The closed chat has a lower `z-index` than the window, so the window's buttons can be tapped even before the script has run.
- Symptom before: on a phone the button lay over "Accept all", on a right-to-left page over "Settings", and a tap opened the chat.

## What when the chat's own window is open beside the cookie window?
- The one touched or focused last lies on top (`touched()`, class `pg-cc-front`). On a phone the open chat fills the screen and the cookie window waits under it.

## What about a kiosk's Exit button?
- It has the lower right corner, over everything. Where it is drawn the chat stands 64 px higher (`--pinegrap-chat-exit`, by `body:has(#software_kiosk_logout_button)`), its full screen window on a phone ends above it. With the cookie window open the order is window, Exit, chat.

## And a phone's bar at the bottom edge?
- Both add `env(safe-area-inset-bottom)`. It is 0 unless the design's viewport says `viewport-fit=cover`.

## What else stands at the bottom?
- "Added to wishlist" and "sending" lines (`pg_wishlist.js`, `pg_send_once.js`) take no taps. The cart notice stands at the top right. No shipped template or block has a bar fixed at the bottom, and the software draws no WhatsApp or phone button there.

## A trap met here
- `classList.remove()` of a class that is not there still counts as a change of the attribute: a MutationObserver on `class` that calls it each time never ends and the page hangs. Write only what changed.

Tests: `tests/site_bottom_corner_test.php`. In a browser: `Emulation.setSafeAreaInsetsOverride` gives Chromium an inset.

Related: docs/memory/platform/cookie-consent-notice.md, docs/memory/ui/site-chat-text-size.md, docs/memory/platform/kiosk-warning-and-tabs.md
