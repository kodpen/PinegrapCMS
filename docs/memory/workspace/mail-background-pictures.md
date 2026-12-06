---
name: mail-background-pictures
description: E-mail pane: after Show pictures a set-aside background goes back as the background attribute on table parts and as a CSS background-image elsewhere, so the mail body's picture shows (#13536)
module: guarded_frame
---

## How does Show pictures put a background back?
- `pg_guarded_frame_mail_script()` reads each `data-pg-background` (left by the cleaner, `mail-html.md`) and passes it through `outside()` (http(s), not the site's own host, `mail-own-host-pictures.md`).
- On `table`, `thead`, `tbody`, `tfoot`, `tr`, `td`, `th` it sets the `background` attribute. On any other element it sets `style.backgroundImage = url("…")`, with `\`, `"` and line breaks CSS-escaped. A browser draws the `background` attribute only on table parts and `body`.

## Why not the attribute everywhere?
- The cleaner moves the mail's `<body>` look onto a wrapping `<div>` (`pg_mail_html_clean()`), so the body's background lands on a `div`, where the attribute is ignored. Setting the style through the DOM is not blocked by the frame's policy (`img-src https: http:` with pictures asked for).

## What did it fix?
- #13536: a newsletter or greeting mail with `<body background="https://…">` offered Show pictures; pressing it changed nothing and the picture never loaded.
- Test: `test_workspace_mail_frame_background_pictures` (tests/workspace_mail_frame_test.php, under Node).
