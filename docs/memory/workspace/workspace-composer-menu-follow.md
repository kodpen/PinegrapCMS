---
name: workspace-composer-menu-follow
description: A menu of the writing box (attach, emoji, insert, send later) follows its button and stays open when the phone's keyboard goes down; every other menu closes on a resize
---

## Why does a menu of the box stay open when the phone's keyboard goes down?
- A tool of the box (attach, emoji, insert and its table picker, send later) calls `ctxFollow(button)` before `ctxMenu()` / `floatBox()`; the menu then stands at the same offset from that button. Opening it takes the focus from the field, the keyboard goes down and the window grows (#10256; the owner met it on a phone, 2026-11-17: the menu flashed and closed).
- A resize that keeps the width, a visual viewport change or a scroll re-places such a menu (`ctxAfterChange()` says place or close, `ctxPlace()` reads the button's new place a moment later, after `bindFit()`); a new width (a turn of the phone) closes it. A choice, a tap outside or Esc closes it, and the focus goes back as before.
- Every other menu (a message's row, a header) still closes on a resize or a scroll of its list. Test: `tests/workspace_composer_menu_test.php`.

Related: docs/memory/workspace/workspace-channel-composer.md
