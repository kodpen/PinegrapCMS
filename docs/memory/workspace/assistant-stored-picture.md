---
name: assistant-stored-picture
description: An assistant gives a stored post (kinds form, record_new) and a stored page (kind page) a picture: a file's id, who may use it, what the card shows, what becomes of the old one
---

## How does an assistant give a stored post or page a picture?
- A post: an upload field of its form takes the id of a file on the site, beside the text answers, in the kinds `form` and `record_new`.
- A page: the kind `page` takes a file's id for the page's own `og:image` in `page.page_meta_tags`; empty takes it off. A picture inside a page's content is the Studio's work.

Related: docs/memory/workspace/product-pictures-card.md, docs/memory/designer/designer-meta-tags.md, docs/memory/designer/record-media-field-share-image.md
