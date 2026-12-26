---
name: notice-never-covers-controls
description: A toast never covers what the person presses next: in the Workspace it stands above the message box, an open drawer's or dialog's foot and a phone's keyboard; toastLift(), toastHidden(), the watch
---

## Where does a toast stand?
- Above the controls at the foot of what is open: the Workspace channel's message box (attach, `@`, `#`, Send), a drawer's foot, a dialog's foot. One rule at every width.
- In the corner as before where no foot is under it: at 1440 px a drawer from the right has its foot beside the toast, so nothing is lifted.
- Why: at 390 px a toast is as wide as the screen, so an error covered the button that had just come back, and a notice covered the box's own buttons (#21301).
- For its five seconds it may lie over the conversation or a form's fields, which scroll; its Close takes it away.

## How is the height measured?
- `toastLift(box, feet, whole)` in `assets/js/workspace.js` (pure, `tests/workspace_toast_stand_test.php`): a foot that meets the corner lifts it to the foot's top; a second one met on the way up lifts it again; the corner never leaves the window.
- `toastStand()` sets the container's `bottom`. A `ResizeObserver` on the container and on every `.ws-composer-wrap`, `.drawer-footer`, `.dialog-footer` of its host, and the window's `resize`, call it again: the box grows with its words, a closing drawer gives the container back to the body.
- Observing anew is told of on the next frame, so while a notice stands `toastStand()` runs on every frame and follows a box or drawer that moves. With none left it rests (`toastIdle`); before #21450 it kept running 60 times a second until the page was left.

## Where does it stand when a phone's keyboard is up?
- Above the keyboard: while the page is not zoomed in, the height is measured from the visual viewport's bottom edge, because iOS and Chrome on Android shorten only the visual viewport. `toastHidden(view, whole)` (pure) is what the keyboard hides; `toastStand()` adds it under the lift and is called again on that viewport's `resize` and `scroll` (#21442, PR #21450).
- Zoomed in (`scale` over 1.01), or in a browser without `visualViewport`: as without a keyboard.
- Seen in Chromium at 390 x 844 with an imitated visual viewport, never on a real phone.

## What else stands at the window's foot on a phone?
- On the keyboard too: the @ and # lists (`pickerView()`), the agent questions' sheet (`--ws-qs-under`), New task and, from #21450, the picker of a task's value (`.ws-tr-pick`: people, day, "Add"), all by `--ws-tr-kb`. Before, that picker and its search field stood under the keyboard.
- Follow their button instead: the writing box's menus and emoji list (`workspace/workspace-composer-menu-follow.md`).
- Still measured by the window: a drawer's own foot (the New poll form's too), the column menu's sheet on the board (`.ws-cb-sheet-layer`, it holds the name field), the call's card (`.ws-call`), the emoji list opened from a message.

## Which screens have it?
- Every Workspace screen that calls `toast()` or `uploadCard()`. Other panel screens' toasts (`pgToast()` with no `container`) keep their corner: `backend.src.js` is read on every load and does not measure.
- Design examples › "Toasts" shows a toast's look, not its place, so it says nothing of this rule.

## What else covers nothing?
- Under 992 px the messages pane keeps a foot of the timeline switch's height (`.ws-pane-row > .ws-pane`), so the last card's buttons stand above the switch at the conversation's end (`workspace/workspace-channel-timeline-rail.md`).

Related: docs/memory/ui/panel-toasts.md, docs/memory/workspace/workspace-notices-over-drawers.md
