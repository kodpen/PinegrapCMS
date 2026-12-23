---
name: site-chat-text-size
description: The site chat window (#pg-chat-site, chat.php) follows the browser's text size with max(px, rem); which boxes grow, the message box's ceiling, how to try it on a sandbox
---

## How is the site chat's text sized?
- Every `font-size` of the `#pg-chat-site` style block (`pg_chat_render_site_widget()`, `chat.php`) is `max(13px, .8125rem)`: the px and the rem are one size at a 16 px root. Symptom before (#18003): at a browser text size of 24 px the page grew and the chat stayed at 10 to 15 px.
- Why not the rem alone, as the panel chat has it (`chat-window-contrast.md`)? The chat stands on designs written by others; many set `html { font-size: 10px }` (the sandbox's starter site does) and the rem alone would shrink there. On such a design a larger browser text size changes neither the page nor the chat.

## Which boxes grow with it?
- The window (`max(340px, 21.25rem)` by `max(480px, 30rem)`, inside its `max-width` and `max-height`), the unread badge, the file tag, the avatars, the emoji grid and the message box's least and greatest height. Icons, buttons, paddings and the puzzle check stay px: the puzzle's sizes are also in the script.
- `autoGrow()` in `chat_site.src.js` (and its hand-patched twin `chat_site.min.js`) reads the message box's computed `max-height`, 96 if it cannot be read: the ceiling is written once, in the style block.
- Pinned by `tests/chat_site_text_size_test.php`.

## How is a larger text size or a blocked cookie tried in a browser?
- Text size: Chromium with `--blink-settings=defaultFontSize=24`; on the starter site also give the page `html { font-size: 100% }`, else nothing grows.
- Cookies: a profile whose `Default/Preferences` holds `profile.default_content_setting_values.cookies: 2`, in the full Chromium (`channel: 'chromium'`); the headless shell ignores the profile.
