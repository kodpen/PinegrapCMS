---
name: workspace-file-groups-screen
description: The screen of file groups (FG3): one upload card and group sent, the grid and file rows, a tile's menu, Quick Look, the pin bar, the guest page
module: ws_file_groups
---

## How does the screen send a group?
- `uploadFiles()` (`workspace.js`) posts the waiting files one after the other, the words with the first; with two files or more (never a recording) each next `ws_attach` / `ws_library_attach` carries `group`: the head's id.
- The head is the first file's message; an answer's `file_group` names the group it joined, and a file the server posted alone (0, the eleventh) heads a new one. A `/create` command's file heads none.
- One upload card for the send: "Uploading 2 of 5…", the file going, one bar over the bytes of all the files (a file manager copy counts no bytes), Cancel. A refused file is a line on the card while others follow, else a notice. Cancel stops the files not sent; those sent stay as their group.

## How is a group drawn in a channel and a discussion?
- A member whose head is loaded is never drawn as a message (`drawnInHead()`); the head draws `fileGroupNode()` under its words: pictures and videos as `.ws-file-grid` (2 side by side, 3 in a row, 4 in two rows, 5 and more as 4 with "+N" on the last), other files as `.ws-file-set-row` with today's file card. One picture alone draws as a single picture.
- A tile crops to a square (the picture's `thumb`), shows the skeleton until read and a play mark on a video (its frame and length where the server reads frames, `workspace-file-video-frame.md`). The veil is `--pg-media-mark-bg` at 66 % under `--pg-media-mark-fg`: 4.5:1 over a white picture.
- A screen reader hears a list named "N files"; each tile is a button named by its file (the "+N" tile: "N more files").
- A file arriving through sync redraws the head in place (no move, no motion); a head's changed `file_group` is taken from the sync too.

## What does a tile's menu hold?
- ⋯ on hover or focus, a long press or right click (`onContext()`): View or Open, Edit picture, Edit text, Download, the share items, and "Delete this file" for whoever may delete the head (`ws_delete` with `file: 1`).
- The head's own Delete asks "Delete this message and its N files?".

## What does Quick Look step through?
- A picture opens the lightbox over the group's pictures in their order; "+N" opens the first hidden one. A video, a PDF or a text file opens its own preview: the lightbox draws pictures only.

## How does it read elsewhere?
- Pin bar: `ws_channel_pin_present()` gives "N files" when the head has no words and `thumb`, the first picture's (`ws_file_group_face()`, pure). A head that gave up its file, with no words and one file left, reads that file's name (`face['name']`); it read empty before #12370.
- Guest page (`workspace_guest.js`): the same grid without a menu; a tile opens the file in a new tab. Its payload carries `file_group`.
- Design examples: pattern "Files sent together" (`pg_look_examples_file_group_pattern()`).
- Not done in FG3: a reply's quote naming "N files" and its thumb.
