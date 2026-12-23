---
name: designer-new-page-frame
description: What a new page of a design starts with - the shared components more than half of the design's pages carry, before and after an empty main; the "Add Page" window's choice; the API's parameter
---

## What does a new page of a design start with?
- With "This design's header and footer" chosen in the "Add Page" window (the choice it opens with), the page starts with the design's frame: every shared component that more than half of the design's pages carry, and an empty `main` between them. "Blank page" starts with nothing, as every new page did before.
- No page a site already holds changes. The symptom it fixed: a first "About us" page of a shop ended with a generic menu, because the shop's own header stood only under "Shared" > "In this design" (#19272).

## Which components count, and where do they stand?
- Counted over all of the design's pages outside the Recycle Bin, e-mail pages and drafts too: 31 of 38 counts, 19 of 38 does not. A design with one page counts that page's components.
- Only a component placed at the top level of a page counts; one inside a section is that page's content. A system widget (the newsletter band) is not a shared component here, and one that no longer exists is left out.
- Before or after the main content is where most of those pages carry it, in their order. A page's main content is its `main` element; without one, its first top-level part that is not a shared component.
- A component comes as most of those pages place it: the same variant and the same fields of its own.
