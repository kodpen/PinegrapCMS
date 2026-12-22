---
name: chat-window-contrast
description: Panel chat page colours readable in both themes (own lines as a channel's, read ticks, current row, emoji tool, send button) and text and box sizes in rem
---

## How are a person's own lines drawn?
- As a Workspace channel's (`.ws-msg`, `.ws-msg-body.pg-chat-text`), on the page and in the frame alike (`workspace/direct-messages-site-visitors.md`): no bubbles. The own-message bubble on a fixed `#1565c0` to `#6f42c1` gradient went with them (`.pg-chat-bubble-me` is gone).

## What do the ticks on an own line use?
- The read tick `--pg-fg-2`, the seen tick `--pg-primary-fg-emphasis` (`.pg-chat-tick`, `.pg-chat-tick-seen`): the theme's inks, readable in both themes. The site chat `#pg-chat-site` keeps its white and `#9ff3ff` ticks on its own bubble.

## Which other chat controls changed?
- The switched-on emoji button (`.pg-chat-tool-on`): `--pg-primary-fg-emphasis` (4.8:1 light, 6.6:1 dark; the primary was under 2:1 in light). The open conversation's row sits on `--ws-soft`.
- The send and record-stop button keeps the `--pg-primary` fill with a `--pg-on-accent` icon (7.7:1); its disabled rule is unchanged.
- Left as they are: the emoji category tabs (colour glyphs) and the site chat `#pg-chat-site`.
- Windows High Contrast (forced colours): an `@media (forced-colors: active)` block at the end of the `#pg-chat-root` style gives the list column a `CanvasText` edge and the open conversation's row `forced-color-adjust: none` on `Highlight`/`HighlightText`; the focused row's `outline: 0` became `outline: 2px solid transparent`, which forced colours paint. Pinned by `tests/forced_colors_widgets_test.php`.
- Pinned by `tests/chat_window_contrast_test.php`: the ticks' inks, no own bubble, the emoji button and the send button.

## Why are the page's text and box sizes in rem?
- So the chat grows with the browser's default text size. Every `font-size` in the `#pg-chat-root` block was px (9.5–13 px), while Bootstrap's rem text inside it doubled at a 32 px default and outgrew the 13 px name above it.
- Now text is rem at the 16 px base, the chip's line height is unitless, the list column is `minmax(16rem, 20rem)`, and the composer (min/max height), emoji grid, file tag and avatars are rem too. The site chat `#pg-chat-site`: `site-chat-text-size.md`.
- `chat_backend.src.js` sets the header title, @username and AI badge in rem, and the composer grows up to the textarea's computed `max-height` (96 if it cannot be read) instead of a literal 96.
- Pinned by `tests/chat_window_text_size_test.php`.
