---
name: site-complete-studio
description: Plan site-complete, SC5-SC8: capabilities from the brief (member posting, collections, booking), content and pictures, the completeness check, the Studio assistant's tools to do the same later
---

## What does SC5 change?
- A capability list taken from the templates, each with its pages, folders and forms.
- Member posting: an entry form on a registration page; its list and view public under a live rule; submitter-only views; comments that need sign-in; a moderators' desk in private (`designer/design-template-forum.md`, `-moderation.md`).
- Collections: form, list and detail (jobs, fleet, listings); booking (`designer/design-template-booking.md`); events and tickets; courses.
- The plan request gets the list and names what the brief asks for. Each capability becomes rows on the plan screen, with who may open each page.
- What the list cannot make is written on the plan screen before the run ("Describe it cannot make … yet"), never left out silently.

## What does SC6 change?
- The texts see the brief (#17153). A drawn box may carry kind, picture and buttons; a catalog only from its own word (#17165, #17166).
- Free photos from Openverse by the brief's words (`ws_canvas_ai_photo_search()`, `includes/workspace/canvas_ai_photos.php`), saved in the site's files. A home intro may be a carousel of three. A banner may be drawn on the Artifact Canvas (`draw_canvas`) when Pinegrap AI may draw.
- The contact page takes the kit's contact form (#17168).

## What does SC7 change?
- Before "Site is ready" the run puts every made page through the editor's publish review (`_pageLevelIssues()`, `_sdAudit*` in `style_designer.src.js`): broken links, a form with no action, no H1. It fixes what it can (links to a renamed page) and names the rest on its last line.

## What does SC8 change?
- The Studio assistant (`includes/designer_ai.php`) has page, component and list tools only: no folder, access, form, page type, photo or Canvas tool.
- New tools, each a proposal a person applies: add a kit part or a capability to the design; a folder with its access; a form with its fields; a page of a type; `find_photos` and a Canvas picture for a page.
- A later request ("a page where members post recipes, members only") is then done with the same builders, not refused for want of a tool.

## What do SC6b and SC8b change?
- SC6b, left by SC6a (#17329): a banner drawn on the Artifact Canvas (`draw_canvas`) for a made site when Pinegrap AI may draw; without that right the run keeps the free photo. `designer/site-photos.md` names it.
- SC8b, left by SC8a (#17311): the Studio assistant's tools for adding a capability to the design (member posting, collections, booking) with SC5's builders, `find_photos`, and a Canvas picture for a page; each a proposal a person applies. After SC6b.

## Tests?
- Each step its own. SC5 maps a forum brief and a shop brief to their rows.
