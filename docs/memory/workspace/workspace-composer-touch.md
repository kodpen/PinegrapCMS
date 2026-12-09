---
name: workspace-composer-touch
description: Workspace fields on a touch screen: 16px so iOS does not zoom (tipFieldClass(), ws-tip-touch, --pg-text-field-touch, selectors heavier than .pg-input-sm), the table size picker's 2.5rem cells
---

## Why are the box's fields 16px on a touch screen?
- iOS Safari zooms the page in when a field under 16px takes the focus and leaves it zoomed; `pg-input` and `pg-input-sm` are 14px and under. `tipFieldClass(touchScreen())` in `workspace_editor.js` gives the link tip, the find bar and the insert menu's windows (block title, table formula, code language, calculation decimals and unit) `pg-input ws-tip-touch` (16px) on a touch screen, `pg-input pg-input-sm` under a mouse (since WL9). Test: `tests/workspace_editor_tip_fields_test.php`.
- The Title field of a channel note's Write a note and Edit windows (`writingBox()` in `workspace_channel_notes.js`) takes `ws-tip-touch` on a touch screen through `titleTouchClass()` (bug hunt 2026-12-01, `tests/workspace_channel_notes_js_test.php`).
- On a touch screen (`@media (pointer: coarse)`) the emoji search (`.pg-input.ws-emoji-search`), every Workspace bar's search with the Notes and Board tabs (`.pg-input.ws-bar-search > input`), the poll window's fields (`#ws-poll-form .pg-input`), the tip fields (`.pg-input.ws-tip-touch`) and the code and calculation areas (`.pg-input.ws-code-edit`) read `--pg-text-field-touch` (16px) (#10552, PR #10592).
- Start a discussion's Title (`startThread()`) and Channel info › Quiet hours' From and To (`quietHoursPart()`, copied to the drawn time box) in `workspace.js` carry `ws-tip-touch` always: its rule exists only under `pointer: coarse`, so a mouse keeps 14px and 13px (#12699).

## Why must a touch selector be heavier than `.pg-input-sm`?
- The touch block stands before `.pg-input-sm` and `.pg-input > input` in `backend.src.css`; a selector of the same weight loses to them, so the emoji search fell back to 13px (#12699). Each touch selector has two classes; `tests/workspace_phone_touch_test.php` checks the weight.

## How big are the table size picker's cells?
- On a touch screen 2.5rem (6 columns fit 320 px), as the emoji items; 1.4rem under a mouse (#10551, PR #10592). Test for this file's touch rules: `tests/workspace_phone_touch_test.php`.

Related: docs/memory/workspace/workspace-channel-composer.md
