---
name: prototype-modern-research
description: What other tools ship for a prototype or site map screen and how they keep it simple (web research, 2026-11-29): twelve features with their evidence, which were taken, which left out
---

## Why was it read?
- Owner (2026-11-29, agent channel message 15720): before the plans, the five to ten features that add the most value to the Prototype view are researched and put into the drawings and the plans. What was taken: the screen (`designer/prototype-screen.md`, `designer/prototype-far-and-states.md`) and `plans/prototype-features.md`.
- Read from the tools' own help pages and their request forums. "Unverified" below means a page that refused the read; a vendor's review page counts as weak evidence.

## What do the tools ship, most valuable first?
- A site map (tree) as the first view, with a branch folded: Slickplan, FlowMapp, Octopus.do, Relume, Wix Studio. Wix tells agencies to share it so the client "approves the structure before design".
- Arrows on demand: Figma shows a viewer no connection until one is asked for. The view already draws only the selected frame's arrows (`prototype-focus.md`).
- A page's status on its box, with a filter: Slickplan, Octopus.do, FlowMapp, Wix Studio, Figma's sections. Figma's request for more statuses: 31 likes, 34 replies.
- Named flows, each with its own link and a list in the viewer: Figma; Penpot and Adobe XD unverified.
- A legend, help at the step and empty states, never a forced tour: NN/g finds tutorials are "frequently skipped" and bring no better task performance.
- What a reviewer opened on a shared link: Figma does not ship it; its request has 22 likes and 19 replies, one from an agency that cannot tell whether a client clicked through.
- A device size switch while playing: Axure's player. Figma's request for a device per flow is the strongest signal found: 277 likes, 207 replies, 35.9k views.
- A walk with a note on each step: Overflow's stories, Axure's notes panel, Figma's flow descriptions. Evidence: vendors only.
- The map as PNG, PDF or CSV: Octopus.do, FlowMapp, Wix Studio. A FlowMapp reviewer takes it "to client meetings".
- Journey checks (dead ends, clicks from the start page): no prototype tool does it alone; SEO crawlers flag a page more than three clicks deep.
- Real traffic on the map: Slickplan (GA4 figures per page); Webflow's click maps unverified. No reviews found, yet no design tool has the site's own figures, and this product does.
- A click test with a task and a missed-click map: Maze, Lyssna. Large.

## What was left out, and why?
- Sticky notes and coloured sections: comments and the bands cover them; no evidence for this audience.
- A minimap: the one request read had one like. Search, Fit and zoom to a frame are there.
- Following another person's view: of little use to one designer or a small agency, and large.
- The click test: a product of its own; the viewer's missed click already flashes the links.
- A first-run tour: the research speaks against it; the legend and the empty states take its place.

## How do the best tools keep such a screen simple?
- The graph stays hidden until asked for; the first view is pages and sections, not links.
- Seldom-used controls stand behind a second control (NN/g, progressive disclosure).
- Help shows at the step, can be closed and found again.
- A viewer starts from a list of named flows, not from the whole map.

## Where are the sources?
- help.figma.com (articles 4411431245335 prototype connections, 360039823894 flows), forum.figma.com (threads 16717 statuses, 27737 prototype views, 36339 device per flow, 747 minimap).
- help.slickplan.com (expand-collapse, change-page-status, ga-top-pages), octopus.do/sitemap/features, help.flowmapp.com/help/export, support.wix.com (Studio visual sitemap).
- docs.axure.com (prototype player), overflow.io/stories, help.maze.co (heatmaps), nngroup.com (onboarding-tutorials, progressive-disclosure), help.oncrawl.com (page depth).

Related: docs/memory/designer/prototype-view.md, docs/memory/designer/prototype-view-rules.md
