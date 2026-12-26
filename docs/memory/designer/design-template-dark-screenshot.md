---
name: design-template-dark-screenshot
description: Menu links and the search icon black on a dark header in a screenshot: taken inside Bootstrap's 0.15 s colour transition, not a fault of the template
module: designer
---

## Why are the header's menu links and search icon almost invisible in a dark screenshot?
- The screenshot was taken right after a script set `data-bs-theme="dark"` on an open page. `.nav-link` and `.btn` move their colour over 0.15 s, so they are still the light page's black while the background, the logo and plain links have changed at once.
- Measured in Boutique (2026-12-25): at once `rgb(0, 0, 0)` on `rgb(33, 37, 41)`, 400 ms later white, 15.4:1. With the design's Colour mode on Dark the page opens white on dark from the first paint, the same under each look and each palette set alone.

## How is a dark page photographed?
- Set the design's Colour mode to Dark ([[design-colour-mode]]), or wait 400 ms after the switch.

Related: docs/memory/designer/design-colour-mode.md, docs/memory/designer/design-template-text-contrast.md
