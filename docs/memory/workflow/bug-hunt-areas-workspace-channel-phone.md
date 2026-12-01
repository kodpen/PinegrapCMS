---
name: bug-hunt-areas-workspace-channel-phone
description: Bug hunt of the Workspace channel screen on a phone (2026-12-01): 390 and 1440 px, light and dark on a sandbox; the note window's Title fixed, issue #12699 for fields in held files, what read clean
---

## What was the area?
- Given on 2026-12-01: the Workspace channel screen at 390 px: the channel list, opening a channel, the head and its menu, the message lines and the tap/long-press bar, the composer and its menus, the tabs (Board, Decisions, Files, Notes, Summary), Channel info, the discussion panel, back navigation. Also 1440 px, both themes.
- Run in headless Chromium on a `setup_sandbox.sh` instance, touch emulated (`pointer: coarse`), the seed channel `urun-lansmani` with a channel note and a discussion added through the panel API.
- `workspace.js`, `workspace_side.js`, `workspace_board_channel.js` and `backend.src.css` were in the files of open PRs #12666 and #12679: faults there went to an issue, not the hunt's PR.

## What did it fix, and what became an issue?
- Fixed (`workspace_channel_notes.js`, `titleTouchClass()` in `writingBox()`): the Title field of Write a note and the note's Edit window was `pg-input` 14px, so iOS zoomed in on a tap; now `ws-tip-touch` (16px) on a touch screen (`workspace/workspace-composer-touch.md`).
- Issue #12699: on a touch screen the emoji search is 13px again (`.pg-input-sm`, later in the sheet, outranks the touch rule of #10592), every bar's `.ws-bar-search` input 13px (Notes and Board tabs), Start a discussion's Title 14px, Channel info's Quiet hours times 13px.

## What read clean?
- No page wider than 390 px in either theme on any tab, menu or panel opened; no script error in the console.
- The head keeps the way back, the name and ⋮; its menu holds Channel info, Members, Search and the tour (New task is not there by the channel menu's rule: a / command or the Board's New task).
- The tap bar, More's context menu (scrolls inside 844 px), the attach, @, #, emoji, insert and "/" menus stay on screen; the Aa box wraps its tools to a second row.
- Channel info and the discussion panel cover the channel; the discussion head's name is cut with an ellipsis. The Notes tab rows keep the Files tab's 55% name rule.
- The expanded box's "Ctrl+Enter to send" hint is hidden while the keyboard is up (`body.ws-keyboard`), as decided in #10592.
- Back: the Workspace changes its address with `replaceState` only, so the browser's Back from a channel, Channel info or a discussion leaves the Workspace; not reported (a behaviour, no fault of the phone layout).

## What was not reached?
- Files with real files, a canvas, a call (calls off on the sandbox) and the Memory tab (no agent in the channel).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-workspace-phone.md, docs/memory/workspace/workspace-composer-touch.md
