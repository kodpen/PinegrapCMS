---
name: site-chat-keyboard
description: The site chat window (chat_site.src.js and its hand-made twin) without a mouse: a picture is a link, a member's list rows open with Enter, the puzzle piece moves with the arrow keys
---

## How does a picture in the site chat open?
- `attachmentNode()` puts the preview in `<a href target="_blank" rel="noopener">`, as every other attachment; the image's `alt` (the file's name) is the link's name. The link is as wide as the picture.
- Before (#19184) a click handler on the `<img>` called `window.open()`: nothing happened where a script may open no window (the browser inside a social app, a strict pop-up blocker), and the keyboard never reached the picture. The script now calls `window.open()` nowhere.

## How do a signed-in member's list rows open?
- `listItem(key, …)` gives the row `role="button"`, `tabindex="0"`, Enter and Space beside the click, and a `data-pg-chat-key` (`conversation:<id>`, `user:<id>`), as the panel's `activatable()` does.
- `renderList()` draws the list again on every refresh (15 s) and gives the focus back to the row that had it. Leaving a conversation focuses its row, else the current tab.
- Before, the rows had only a click listener: the keyboard reached the tabs and no conversation.

## How is the puzzle solved without a pointer?
- The piece is a `role="slider"` named by the hint: the arrow keys move it by 5 px (the server takes 4 points of 100 to either side), Home and End go to the edges, Enter or Space drops it.
- It takes the focus when the puzzle opens, and the message box gets it back once solved. The Enter that sent the message, still held, checks nothing; nor does a piece still at the start: a wrong place costs one of five tries.
- The piece's `clip-path` cuts off a ring drawn on it, so the picture around it carries the ring.
- Before, the piece answered pointer events only: a visitor without a mouse could send no first message while the puzzle was on.

## How is the .min file made?
- `chat_site.min.js` is no `pg_js_bundles()` bundle: every change of the source is made in it by hand in the same PR. There the piece's move is `pgPiece()` and the row's focus `pgRow()`.

PR #19300. Test: `tests/chat_site_keyboard_test.php`.

Related: docs/memory/ui/site-chat-text-size.md, docs/memory/ui/chat-window-keyboard.md
