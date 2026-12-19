---
name: image-editor-full-screen
description: The Artifact Canvas full screen button: window class, browser full screen on the inner .pgie box (never the dialog), Escape, fullscreenchange, the talk live region that scrolls the dialog
---

## What does the full screen button do?
- `Editor.prototype.setFull(on, fromBrowser)` in `assets/js/pg_image_editor.js` toggles `.pgie-dialog--full` (the dialog fills the window), the button's icon, title and `aria-pressed`, then asks the browser's full screen of `this.root` (the `.pgie` box inside the dialog) with `requestFullscreen()`.
- Leaving: the button again, or Escape once nothing before it in `onKey()`'s order is open (a confirm box, crop, selection, area, an open sheet), calls `document.exitFullscreen()`; the class goes too.
- The browser's own exit (its Escape, F11) fires `fullscreenchange`; with no `document.fullscreenElement` left the editor calls `setFull(false, true)`, which only follows and asks nothing.
- Where the browser refuses (headless Chromium, an iframe without `allow="fullscreen"`, no Fullscreen API) the window class stays: the canvas fills the window.
- Closing the editor (`finish()`) leaves the browser's full screen when `.pgie` holds it.
- The button is hidden at phone width (under 768 px or under 500 px high), where the dialog always fills the window.

## Why the inner box and not the dialog?
- The Fullscreen API refuses `<dialog>` elements: Chromium rejected `dialog.requestFullscreen()` with "TypeError: Dialog elements are invalid" and fired `fullscreenerror`, so Chrome and Edge never reached real full screen, only the window class (issue #16580, fixed by #16602).
- `.pgie` is a child of the modal dialog: it is not inert, its keys still reach the dialog's listeners, and the editor's colours sit on `.pgie` itself, so it draws the same in full screen. Every layer of the editor (menus, confirm boxes, Present's box) is inside `.pgie` or asks full screen itself.

## Why does the dialog scroll when the talk scrolls?
- The talk (`pg_assistant_talk.js`) ends with an empty polite live region `div.visually-hidden` (absolute). `.pg-assistant-talk` is not positioned, so the region's containing block is `.pgie-body`: it escapes the talk's scroller, stands at the foot of the unscrolled lines and makes `.pgie` taller than the dialog.
- `scrollIntoView()` on a talk line, or an answer arriving, then also scrolls the dialog (overflow hidden is still scrollable): the stage moves up by the overflow (6 px in the trials, 134 px with 12 long lines at 1280 x 720, 251 px when an answer arrived).
- The fix (`.pg-assistant-talk { position: relative }` in `backend.src.css`, or the region moved in `pg_assistant_talk.js`) is the talk's own follow-up, not the canvas's; with it the dialog's `scrollHeight` equals its height (tried on a sandbox while fixing #16580 in #16602).

## Tests?
- `tests/image_editor_fullscreen_test.php` (Node): the button asks `.pgie`, never the dialog; pressing again exits; a browser exit only follows.
- The real full screen needs a headed Chromium (`xvfb-run`); headless refuses it.
