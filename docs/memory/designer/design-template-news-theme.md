---
name: design-template-news-theme
description: News Portal template 1.4.1: its fonts only under modern-sharp and no look, no pill buttons, badges or chips, section colours turned from the palette, what was opened
---

## What did 1.4.1 change?
- Its fonts and heading tokens (`--pg-font-heading` Barlow Condensed, `--pg-font-body` Public Sans, weight, tracking, line height) and its reading face `--pn-serif` (Source Serif 4) are declared only under `[data-pg-look="modern-sharp"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants ([[design-template-look-wins]]).
- Under any other look `--pn-serif` is the look's `--pg-font-body`: the tagline, the standfirst (`pn-dek`), column titles and the article body read in the look's body face.
- No `rounded-pill`: the theme toggle, the post page's share links and AI summary button, the status badge of My Articles and the submission page. The section chips (`.pn-pill`) take `--pg-radius-badge` (were 999px). Under modern-sharp all are square; under Pill round.

## How do the section colours follow the palette?
- Each `--pn-cat-<section>` is `oklch(from var(--pn-accent) l c calc(h + N))`: the palette's text colour (`--pg-primary-fg`) turned round the colour wheel, 40° a section (US 0, World 40 … Arts 320), at the same lightness and strength. Opinion is that colour with no chroma (`l 0 h`).
- Same lightness keeps the contrast of `--pg-primary-fg` in light and dark (measured: every section title and kicker at least 4.5:1 in royal, warm-mono, cobalt). A grey palette (warm-mono) gives grey sections: the palette has no colour to give.
- The rule sits in `@supports (color:oklch(from red l c h))`; a browser without relative colours keeps the fixed light and dark pairs of `$section_colours`.
- The newsletter box on `text-bg-primary` had a `btn-warning` Subscribe: now `btn-secondary`, as on every primary band ([[design-template-theme-colours]]).

## What keeps a fixed colour, and why?
- The Breaking badge (`text-bg-danger`), the alerts, the comment status (`text-danger-emphasis`) and the rating stars (`text-warning`) say a status. The e-mail pages keep their inline colours: a mail client reads no theme. The scrim over photos stays black.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-news&page=home&look=…&palette=…`, `data-pg-look` and `data-bs-theme` set on `<html>` in the page: royal, warm-mono, cobalt × modern-sharp, paper, pill, none × light, dark × 1440, 390 px. Fonts, corners, section contrast measured; no sideways scroll, PHP message or console error.

Related: docs/memory/designer/design-template-news.md, docs/memory/designer/design-template-theme-suggestions.md
