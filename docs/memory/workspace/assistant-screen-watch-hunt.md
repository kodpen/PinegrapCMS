---
name: assistant-screen-watch-hunt
description: Bug hunt of "Watch my screen" (#17399): secrets inside cells and notices, shut drawers, covers that missed after a scroll or zoom, another tab shared, Stop in one tab, the screens marked secret
module: assistant_panel
---

## What did the text tell that it must not?
- A secret part inside a table cell, a notice, a button, a heading or a label: `textContent` / `innerText` of the outer element took it along. `words()` in `pg_assistant_watch.js` now walks the node and says "(not read)" in its place.
- Fields named for a card's verification number, a subscription or licence key, `pwd`, `cc-number`, `cc-csc` or a one-time code: added to `SECRET_NAME`.

## What did it tell wrongly or not at all?
- A shut drawer (`visibility: hidden` keeps its boxes) was read as if open: on Create User and the dashboard most of the text was not on the screen. `unseen()` asks the style and `checkVisibility()`.
- A cell with a hidden input or a checkbox lost its words; only a table's first body was read; a Save button drawn as `<input type="submit">` was never named; on a cut text the focused element was lost. An open dialog that stands inside the page was told twice.

## What did the picture show uncovered?
- The shared video runs behind the page: just after a scroll, or once a dialog shut, the cover stood where the secret is now and the frame showed it where it was. While sharing, the secret boxes are looked at every 0.2 s and no frame is given until they have stood still 0.8 s; the text goes without it.
- With a pinch zoom the covers missed: they now follow `visualViewport`.
- Another panel tab chosen in the browser's window has this tab's shape, so its fields went uncovered: refused by the tab's own capture handle. A browser without handles is taken at its word.
- Secret parts in a frame of this site are covered too; another origin's frame cannot be read or covered.

## What did "Stop" leave on?
- The other open tabs: each went on reading its screen with every line (the server dropped it) and sharing its tab. The sharing also stayed on when the switch was refused, or turned off while the browser still asked.
- The last look's text stayed in `data/temp/assistant_look_<user id>`: it goes with the switch, and a look that waits answers "off" at once.

## Which screens were marked?
- The device pairing QR code, a new user's set password link, the calendar address, a carrier's webhook address, one-time links and their QR code, a quote's guest link, the accountant's link and its QR code, a cart quote's link, a page bundle's share addresses, the product feed address, the subscription key, a card number and verification number shown whole on View Order.

## What was left unmarked on purpose?
- Public by design: the Unsplash and IndexNow keys, an application's key, the meeting link, callback addresses without a token, the health address. A masked card number.
- `mfa.php` and the account security page: no Assistant column is printed there.

## What read clean?
- The gates (`ws_talk_screen_view_of_request()`, the panel's place, the asker's own look), the token of the actions, the JPEG check, the file keys, the cleaning and its cuts, a list of 3,000 rows (0.1 s). No request goes on a key press.

## Tests?
- `tests/assistant_screen_reader_test.php`, `tests/assistant_screen_picture_test.php`, `tests/assistant_screen_look_test.php`, `tests/assistant_screen_view_test.php`.

Related: assistant-screen-view.md, assistant-screen-picture.md, assistant-screen-look.md, assistant-screen-view-switch.md
