---
name: comments-widget-time-share
description: The comments widget's Time option (date or how long ago, the __comment_time token) and the Share link's use of the device's share sheet.
module: widgets_comments
---

## What does the Time option do?
The comments widget's Display section has **Time**: *Date* (default) or *How long ago*. It sets option `time` (`date`/`ago`) in `pg_comments_widget_options()`. It fills the `__comment_time` token; `__comment_date` and `__comment_datetime` are unchanged.

## Why does Time change nothing on a shipped design?
The shipped designs and the first starter bind `__comment_date`, which the option leaves alone. The Display section then says so under Time and names the value to bind (`_sdCommentsTimeUnused()`, #23525): a layout with a comment date and no `__comment_time`.

## How is the short time written?
`pg_comments_widget_short_time($seconds, $date, $words)`: under 60 s "now", under an hour "{n} min", under a day "{n} h", under a week "{n} d", from a week on the date (`get_absolute_time` type date). The words come from `pg_comments_widget_time_words()` (`lang('now')`, `lang('{var:1} min')`, `lang('{var:1} h')`, `lang('{var:1} d')`).

## What markup does a node bound to __comment_time get?
A semantic text tag (span, p, div…) becomes `<time>` with `datetime` (ISO) and `title` (the full date and time, shown on hover). While Time says How long ago it also gets `data-pg-comment-time` (Unix stamp), `data-pg-comment-date` and `data-pg-comment-time-words` (JSON); `frontend.js` (`short_time`) rewrites the text every 60 s so a page left open stays right. The server's text is the no-script fallback.

## When does the canvas fade it?
Like `__comment_date`: while the page's show-date setting (`pg_comments_show_date`) is off. Recent-comments mode lists it among the tokens it does not fill.

## What does Share do on a phone?
The Share link (`comment_share`) calls `navigator.share({title, url})` where the browser has it (phones, some desktops) and falls back to copying the link (the "Link copied." note, or a prompt). A dismissed share sheet (`AbortError`) does nothing; a refused one, as in an app's own browser, copies the link.
