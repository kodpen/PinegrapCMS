---
name: secure-screens-without-script
description: The visitor screens of output_header_secure() (sign-in, confirm an address, a booking's page) with scripts off: light in a light and in a dark system, data-bs-theme="light" written by the server
module: output
---

## What does a secure screen look like without scripts?
- Light, in a light and in a dark system. `output_header_secure()` writes `data-bs-theme="light"` on `<html>`; Bootstrap 6's `[data-bs-theme=light]` then declares `color-scheme: light` for the page.
- With scripts the early script of `output_control_panel_header_includes()` replaces the attribute in `<head>`, before the stylesheets and the first paint: a kept choice wins, else the system's scheme.

## Why was it unreadable (#19671)?
- Without the attribute `:root` is `color-scheme: light dark`: every `light-dark()` colour (the text) followed the dark system, while the panel's own tokens (`--pg-card-bg`, `--pg-body-bg-rgb`, the accents) stay light until `[data-bs-theme="dark"]` matches. Light text on a light card.

## Why light and not a dark theme from CSS?
- The dark tokens and the `html[data-bs-theme="dark"]` rules of `backend.src.css` hang on the attribute. A `prefers-color-scheme` theme needs a second copy of all of them, kept equal by hand, for the few visitors without scripts.
- A page needs no `<noscript>` rule of its own for this.
- A screen's own dark fill follows `html[data-bs-theme="dark"]`, never `@media (prefers-color-scheme: dark)`: the media query puts a dark card under dark text without scripts, and where a visitor chose light in a dark system (`pg_error_page_html()` did).

Related: docs/memory/ui/panel-colour-scheme-without-storage.md, docs/memory/ui/print-views-light-paper.md
