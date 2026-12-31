---
name: designer-publish-check-queue
description: How many pages the Publish check asks the server about at once (four), what a waiting page shows, and what a page shows whose check got no answer (503, 403, network)
module: publish_weight
---

## How many pages are checked at once?
- Architect (2026-12-31): at most four. The others wait in a queue and start in the order they were asked for, each as soon as one of the four has its answer. Before, every page's requests went out together: a design with about 40 changed pages got 503 from a shared server, then 403 for minutes, and the editor's session was lost.

## What does a page show whose check got no answer?
- Architect (2026-12-31): a check without an answer is not clean. The page says that it could not be checked and offers the check again; it blocks nothing.
