---
name: designer-collab-page-freed
description: A page that becomes free while somebody watches it in the Page Design Studio is laid again from the stored page before it opens, and a refused Publish leaves the page unsaved (#21189)
---

## What happens when the watched page becomes free?
- When the page was written while the window watched, the stored page is laid again through `designer/page_load` before it opens for editing. A Publish that is refused leaves the page unsaved: the browser asks before leaving and the automatic record stays.
