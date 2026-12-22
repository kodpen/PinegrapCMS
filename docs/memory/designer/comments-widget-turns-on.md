---
name: comments-widget-turns-on
description: Placing the Comments widget on a page turns its comments on (pg_comments) with a toast; the "Turn comments on" button; what never turns them on (#15214, #15185)
---

## What happens when the widget is placed?
- A thread (kind `comments`, never a list of recent comments) placed on the page's own tree while the page's "Comments" switch is off: `_sdCommentsOnForPlaced(ref)` sets `pg_comments` to 1 as the switch does (`_setCmtVal()`, `_sdCommentSettingsChanged(true)`), saved with the page, and toasts "Comments are now on for this page, ...".
- The pure rule: `_sdCommentsPlaceTurnsOn(cfg, onPageTree, current)`. On the page tree means `findParent(ref, tree)` and not `_sdComponentOnly()`.
- Called by every placement: `_createSystemWidgetNode()` (a new widget, double click or drop), `handleDrop()` for a palette `shared_ref`, both palette lists' double click of an existing widget, `_sdCommentsMakeDesignable()` and `_sdRegionToWidget()` (both "Make designable" buttons of the fixed block). A widget whose settings are not cached is fetched first; a placement gone from the open tab by then changes nothing.

## What never turns comments on?
- A save, a tab switch or a load: only the act of placing. A page someone switched off stays off until a person acts.
- A list of recent comments; a placement inside a shared component (also a component holding the widget); the screen of a component opened alone; moving or Alt-copying a widget already on the page.
- Undo of the placement leaves the switch on (the page settings are not in the undo stack).
- The site-wide switch, the other 14 page comment settings and the classic block are untouched.

## Where does the warning still show, and what does it offer?
- Comments off (switched off later, a widget brought by a shared component, an older page): "Comments are off for this page: ..." with a "Turn comments on" button (`_sdCommentsOffWarn()`, `[data-sd-cmt-on]`, bound in `bindPropEvents()`), under the switch of the widget's settings and on top of the panel of a node inside the widget (`_sdCommentsOffNote()`). The fixed block's section has no warning.

## What was the reported fault?
- Owner on dev: the widget placed on a new page drew nothing and only named the setting. Reproduced on a sandbox (2026-12-12): the switch held (`page.comments = 1`) and the site drew the thread once it was on; the fault was that placing did not turn it on.

## How was it checked?
- `tests/comments_widget_designer_test.php`: place_turns_on, place_sets_the_switch, place_wiring, turn_on_button.
- Sandbox, Chromium, 1440 px: recent list placed stays off; thread placed turns on with the toast; switched off shows the button; the button turns on; saved page has `comments = 1`.
