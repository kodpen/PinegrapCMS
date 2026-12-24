---
name: kiosk-warning-and-tabs
description: Kiosk mode's page script (software.kiosk, frontend.src.js): the time-out warning as a modal dialog with real buttons, one activity clock and one reset for all tabs, what counts as activity
---

## How is the time-out warning drawn?
- `software.kiosk.show_dialog()` (`frontend.src.js`, hand-patched `frontend.min.js`) opens a `<dialog id="software_kiosk_dialog" role="alertdialog">` with `showModal()` in the pop-ups' box (`software.dialog_style()`). A jQuery UI dialog stood under an open pop-up, whose `showModal()` also made its Continue button dead (#17716).
- A pop-up opened after the warning covers it: `raise_dialog()` looks each half second at what lies at the warning's middle and opens it again on top.
- Named by the message, described by the time left. The number shown changes every second; the `role="status"` line changes only at whole minutes, 30, 10 and 5 seconds, so a screen reader does not read each second.
- Escape does not answer it, moving the mouse neither: only Continue and Exit do.

## Why does a kiosk button sometimes carry `software_kiosk_plain_button`?
- Continue and Exit were `<a>` without `href`: no focus, and "ContinueExit" as one word where the page's style has no rule for `.software_button_primary` (#17715). They are `<button>` now.
- `dress()` compares the button with a classless one; same background and border means the style does not dress it, and it gets the kiosk's own look. A style that dresses the class keeps its look.
- The corner Exit goes above the cookie notice's card (`#pg-cc-card`) where the two meet, on a phone.

## How do several tabs count as one?
- `localStorage` `pg_kiosk_activity` holds the time of the last activity in any tab, `pg_kiosk_round` the present visitor's round `{id, url}`. Each tab looks every half second; without storage it counts for itself.
- Before (#17718) a forgotten tab signed out the visitor at work in another one.
- A hidden tab shows no warning and resets 2 to 5 seconds later than a visible one, so one tab resets and two never at once.
- The resetting tab writes a new round id without a `url`; the others hide their page at once and wait. The page the kiosk starts again on fills in its address and they go there. They never send a second `action=logout`: it could end the session the kiosk has just started.
- No start page after 10 seconds and somebody looks at the hidden tab: that tab resets the kiosk itself.
- The reset page empties `localStorage`; a missing round is made anew by the next page. A page the browser kept (Back) compares its round and leaves too.

## What happens without a connection?
- `software.kiosk.leave(go)`: before the reset (time-out, Exit, another tab's reset) the page asks `kiosk.php?action=keep_alive`. No answer in 15 seconds, an error or an error status: the page is emptied of what the visitor left, says "There is no connection. This page starts again as soon as it is back." and asks again every three seconds.
- Before, the browser's own error page took its place, which no script leaves: a tablet at a stand stayed on it until somebody reloaded it.

## What counts as activity?
- `keydown mousedown mousemove wheel pointerdown touchstart touchmove`, listened to while capturing. `scroll` is left out on purpose: a slider that scrolls by itself would keep the kiosk from ever being reset.
- One listener starts the timer once. jQuery's `.one()` with several names ran once per name and added up to five Exit buttons (#17719).
- A page of the site in a frame (a pop-up) passes its activity to the page around it and draws nothing.

## Tested?
- `tests/kiosk_page_script_test.php`: both scripts in Node as several tabs with one storage and a moved clock.
