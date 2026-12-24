---
name: design-tour-page
description: The tour of a template (pg_design_tour_html()): its bar, page list, desktop/phone, continue button, the frame's message; where it is printed
module: design_previews
---

## What is the tour page?
- `pg_design_tour_html($opts)`: a whole standalone document (own inline CSS and script, light/dark from the system, `noindex`): bar with the template's icon and name, "Template preview · look · palette · sample content", a page `<select>` with an Account and an E-mails `<optgroup>` ([[design-tour-samples]]), previous/next, "n / total", desktop/phone, the continue button.
- Under it the page full size in a frame (`sandbox="allow-scripts"`, so Bootstrap's scripts work; `name="pg-design-tour"`, by which the page knows it is in the tour).
- The frame's page posts `{pgDesignPreview: key}`; the tour takes it only from its frame's window and updates the bar. A link pressed in the page posts `{pgDesignPreviewOpen: key}` and the tour opens that page when its list has it: opened by the frame itself it would carry no session cookie.
- Options: `where`, `template`, `page` (start), `look`/`palette` (absent: the template's own), `local`, `continue_href` (a link, `target="_top"`) or none: a button that tries `window.close()` and then says "You can close this tab.", `continue_label`. '' for an unknown template or one with nothing to show.
- The installer's `design_tour` action (#7409) and `design_preview.php?tour=1` (#7412) print it.
