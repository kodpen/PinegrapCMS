---
name: workspace-composer-menu-follow
description: Writing-box menus and a message's long-press menu opened with the keyboard up follow their button or row when the phone keyboard goes down; other menus close on a resize
---

## Why does a menu of the box stay open when the phone's keyboard goes down?
- A tool of the box (attach, emoji, insert, send later) calls `ctxFollow(button)` before `ctxMenu()` / `floatBox()`; the menu then stands at the same offset from that button. Opening it takes the focus from the field, the keyboard goes down and the window grows (#10256; the owner met it on a phone, 2026-11-17: the menu flashed and closed).
- A resize that keeps the width, a visual viewport change or a scroll re-places such a menu (`ctxAfterChange()` says place or close, `ctxPlace()` reads the button's new place a moment later, after `bindFit()`); a new width (a turn of the phone) closes it. A choice, a tap outside or Esc closes it, and the focus goes back as before.
- Every other menu (a message's row, a header) still closes on a resize or a scroll of its list; a box with a field of its own (the emoji list opened from a message) moves above the keyboard on a touch screen (`workspace-phone-keyboard.md`). Test: `tests/workspace_composer_menu_test.php`.

## Why does a message's long-press menu stay open when the keyboard goes down?
- A long press on a message (`onContext()`) while a text field has the focus (`typingField()`) calls `ctxFollow(row, true)`: the press takes the focus, the keyboard goes down, and the menu flashed and closed (#14543, fixed in #14554).
- Such a menu is placed again on a resize that keeps the width or a visual viewport change, like a menu of the box; a new width closes it. A scroll follows the row only while the keyboard settles (350 ms after opening, 500 ms after the window's last change), then closes the menu (`ctxAfterScroll()`).
- Opened without the keyboard up, a message's menu behaves as before.

Related: docs/memory/workspace/workspace-channel-composer.md
