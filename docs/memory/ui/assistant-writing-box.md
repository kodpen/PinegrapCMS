---
name: assistant-writing-box
description: The Assistant's writing box: "+" with From the file manager, the picker in the Workspace, the context ring's look, the picker list's floating surface
module: assistant_panel
---

## What does "+" offer?
- Owner (2026-12-16): "+" takes a file of the site too, and the picker changes the assistant in the Workspace as in the panel (#15732).
- Where the screen printed the picker (`window.pgPicker`) and `assistant_talk_open` says `library` (`pg_assistant_panel_library()`: `pg_picker_kind_open('channel_file')`, a Workspace member while it is on), "+" is the look's menu of two: "From this device" (the upload) and "From the file manager" (the one picker, kind `channel_file`, `picker-site-lists.md`). Elsewhere "+" opens the device's file dialog, as before.
- The Workspace screen prints the picker in channels mode, so its talk has the menu; panel screens mostly do not print it.

## How does a file of the file manager reach the talk?
- It rides above the field as `{library: id, name}` until the line is sent, as an upload does. `assistant_talk_attach` gets `file_id` (JSON, no form part).
- `pg_assistant_talk_attach_way()` (pure) refuses an id that is no positive whole number with "Sorry, we could not find the file." before the talk is opened; a good id goes to `ws_library_attach` → `ws_library_send()`: a copy, the same refusals, ceiling and who may pick which file (`workspace/workspace-file-manager-files.md`).
- `ws_library_attach` tags a talk's line with `asked_place` as `ws_send` and `ws_attach` do. `assistant_talk_attach` takes `place` from the request (`pg_assistant_panel_place()`), so a file sent in the Workspace's talk reads "Workspace", not the panel.

## How does a sent file show in the talk?
- `ws_talk_line()` carries `file` (name, url) and `ws_talk_view_lines()` keeps a line with a file and no words; the talk draws it under the words as a link `.pg-assistant-line-file`. Before #15732 the talk showed only the words, and a file sent alone was not drawn at all.

## What does the picker do in the Workspace?
- Picking another assistant calls `opts.onPick`; the Workspace passes `showAssistant(key)`: that talk opens in place and the address becomes `?assistant=<key>`. Before #15732 it passed none and the list only closed.

## What does the box keep across a send or a pick?
- After a send or a / command, the field is emptied only while it still holds the sent words (`clearSent()`): it stays open while the request is out, and words typed meanwhile stay. Before #15901 they were wiped.
- Picking the other assistant draws its talk afresh in the same holder; the field's words and the waiting file go with it (`drafts`, by the holder's id), the reply does not.
- Try again after a failed "Go on" takes up the same answer (`failedContinues`); before #15901 it sent "Go on" as a new line with the waiting file and reply.

## How is the ring drawn?
- A ring, not a pie: the conic fill is on `.pg-assistant-ring::after`, cut to a 4 px band by a radial `mask`; the hole is see-through, so it shows the box's own surface in both themes. At 0% only the track (`--pg-quiet`). Colours (accent, warning, danger) and what it counts are `assistant-panel-context.md`'s.
- Before: a pie with a `--pg-field-bg` disc on it; in dark that ground is translucent, so it read as a crescent, at 0% a dark disc.

## How is the picker's list drawn?
- `.pg-assistant-pick-list` shares one rule with the ring's popover and the commands list (`backend_assistant_context.src.css`): `--pg-surface-float`, border, `--pg-shadow-float` and `blur(16px)` together. Its own rule in `backend.src.css` only places it. Before, it had the colour without the blur and the field's words showed through.

Tests: `test_assistant_panel_attach_from_the_file_manager`, `test_assistant_panel_workspace_picker_and_ring` in `tests/assistant_panel_test.php`. Related: assistant-panel.md, assistant-panel-context.md, workspace/assistant-talk-workspace-screen.md
