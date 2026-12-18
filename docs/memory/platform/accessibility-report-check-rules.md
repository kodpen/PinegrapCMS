---
name: accessibility-report-check-rules
description: What each server-side accessibility check reads and leaves alone: alt, link text, pop-up templates, noscript, hidden markup, contrast and target size sizes
module: a11y
---

## What counts as a name or a label?
- `alt=""` is decoration; a placeholder is no label. A link or button is named by aria-labelledby, aria-label, text a screen reader reads, an image's alt, an svg title, then title (`pg_a11y_name()`).
- A label names its field only with something to read (`pg_a11y_label_text()`: text, a child's aria-label, an image's alt, an svg title; the fields inside it and their options left out). An empty `<label for>` or a label wrapping only its field is no label (#16242); the designer's reader (`contentText()` in `assets/js/pg_a11y_reader.js`) reads the same.
- The page title is the first `<title>` outside an inline svg: an icon's svg title passed a page with none (#16242).
- Muted autoplaying audio, like muted video, is no sound and no finding (#16242).
- Generic link text: name and list both pass `fold_keyword_for_duplicates()` (I, İ, ı as i): TIKLA counts (#8621).

## What is never read?
- Hidden markup (`hidden`, `aria-hidden`, inline `display:none`) and the content of `<noscript>`, which a browser with scripts on never shows: a tracking pixel there was listed as an image without alt.
- Title, lang and main run only when the output holds `<html`: a page may answer JSON or a fragment (`visitors/seo-structure-non-html-output.md`).

## How is the heading order read?
- One level down at a time, in document order. An h1 to h6 given another role (presentation, tab) is no heading and skips nothing, as in the designer's reader (#16242); role="heading" counts only with aria-level. A designed pop-up is printed in a `<template>` (`auto_dialogs.php`): each template's headings are an outline of their own, so the page's h2 followed by a pop-up's h4 is no skip; a skip inside a pop-up still is.

## When are contrast and target size measured?
- Only where written inline: both colours (`_pg_theme_contrast()`); an unsure colour, a gradient or an image skips the text. A `background-image` (not `none`) between the text and the background colour, or on the element that carries it, skips it too (#16242).
- A link with href, a button or a field takes its colour from the style sheets: an ancestor's inline colour above it is not its colour, and its text is measured only with a colour written on it or inside it (#16242).
- Large text is 24px, or 18.66px bold; px, pt and rem (16px root) are read, em and % stay unknown. Size and weight are read up to the root, above the element carrying the colours: large text sized on a wrapper was held to 4.5:1 (#16242).
- Target size needs width and height in px; a larger inline min-width or min-height is the size used.
- The designer measures both on the canvas (`designer/designer-audit-contrast.md`, `designer/editor-a11y-measurements.md`).

Test: `tests/a11y_test.php`.
