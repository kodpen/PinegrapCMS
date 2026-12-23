---
name: site-chat-keyboard
description: The site chat window (chat_site.src.js and its hand-made twin) without a mouse: a picture is a link, a member's list rows open with Enter, the puzzle piece moves with the arrow keys
---

## How does a picture in the site chat open?
- `attachmentNode()` puts the preview in `<a href target="_blank" rel="noopener">`, as every other attachment; the image's `alt` (the file's name) is the link's name.
- Before (#19184) a click handler on the `<img>` called `window.open()`: nothing happened where a script may open no window (the browser inside a social app, a strict pop-up blocker), and the keyboard never reached the picture.

Related: docs/memory/ui/site-chat-text-size.md, docs/memory/ui/chat-window-keyboard.md
