---
name: page-cache-site-forms
description: The site form on a page the page cache keeps: its token, drawn time and drawing's key are fetched at the first touch
module: page_cache_forms
---

## How does a page with a site form come from the page cache?
- The form widget marks its form, and the copy holds no token, no drawn time and no drawing's key. The page's script fetches the three when the form is first touched.
