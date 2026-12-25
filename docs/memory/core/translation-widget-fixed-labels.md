---
name: translation-widget-fixed-labels
description: The labels a widget writes into its own attributes (the catalog path's aria-label "breadcrumb"): how they are said in the page's language and kept out of the missing texts
module: widgets_parts
---

## Why did a translated page with a path stay noindex?
- The nav around the catalog path carries the fixed English `aria-label` "breadcrumb": neither a text of the site nor a wording of the software, so it counted as a missing text (issue #21119).
