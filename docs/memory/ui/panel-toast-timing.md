---
name: panel-toast-timing
description: pgToast() timing: danger and warning toasts stay until closed, success and info keep their timer; an equal toast of any kind still shown is renewed, not stacked; one with an action or a link never is
---

## How long does a pgToast() stay?
- `success` and `info`: `opts.delay` ms (default 4000), then they hide.
- `danger` and `warning`: until their Close button is used (`autohide: false`); `opts.delay` is ignored for them. The no-`pgUI` fallback follows the same rule (no timer, Close removes it).

## Why?
- A save or create failure in the corner (inline cell edit, offer save, product attribute create, counter sale with its forced 3.5 s) was gone before a keyboard or magnifier user could reach it, often with nothing else on screen saying what failed. Bootstrap 6's Toast pauses only while the pointer or focus is already on it (WCAG 2.2.1).

## Does a repeated toast stack up?
- No, of any kind: a toast with the same variant and words still shown in the same stack (`data-pg-toast-key`) is kept and its time starts again, with the newer call's `delay` and `sticky` (a stay is never shortened to a timer). Under the pointer or the focus it stays paused and gets its whole time on leaving. The call returns that toast. Only errors and warnings did it before: a refused Workspace button pressed twice stacked the notice, because `toast()` there passes `sticky: false` (#19966).
- One that is fading out (Bootstrap took its `show` class) is not still shown: a new one appears. A repeat while the toast still opens starts no second timer (`opening`): Bootstrap clears only its latest one, and a stray one closed the toast under the pointer.
- A toast with an `action`, a `link` or an `a`/`button` in its `html` has no key and is never folded, sticky ones too: before, a second sticky warning with a button gave back the first one's button.
- `apart: true` asks for the same where the caller listens on the element (the designer's notes; `sdToast()`'s fourth argument).
- A screen reader hears the repeat: the text leaves the accessibility tree (`aria-hidden`) for 100 ms and comes back, which a live region reads as new. The focus stays where it is and nothing blinks.
- The guest page's own notice (`toast()` in `workspace_guest.js`) does the same each time: its words enter the live region 100 ms after the box and leave it with the notice, which only fades. Before, an equal text set again changed nothing in Chromium's accessibility tree, and a gone notice stayed readable.

## Do callers need to change?
- No caller sets anything: the rule sits in `pgToast()` (`backend.src.js`). `tests/panel_timers_test.php` and `tests/panel_toast_equal_test.php` pin it.

## Where does it sit?
- On the body under the panel's top bar, `#pg-toast-container` starts at `top: var(--pg-navbar-h)` with z-index 1025: under the bar (1030), above sticky bars (99, 1020) and the DataTables floating header (3). `placeToastContainer()` sets it on every `pgToast()`, after `pgUI.hostLayer()`.
- Why: at `top-0` and 1090 a lasting error toast covered the bell, the account button and the header menus they open (they sit in the bar's stacking context, not the top layer).
- Inside an open dialog (moved there by `hostLayer()`) or on a screen without the bar it keeps `top-0` and 1090.
- On a phone the open Assistant column (1040) covers the screen: there the container stands at 1045 (`backend.src.css`, `!important` over the inline value, #22626). Before, the column's own notices stood unseen behind it.
- The open chat panel (1080) covers a toast where they overlap, as it covers the header menus. `tests/panel_toast_place_test.php` pins this.
