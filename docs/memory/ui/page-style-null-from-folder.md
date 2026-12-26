---
name: page-style-null-from-folder
description: A page row whose page_style is NULL or empty takes its folder's style: who wrote NULL (Create Page for a basic user), which readers must take it as 0, what a visitor and an administrator see; #21762
module: forms
---

## What does an empty page_style mean?
- `page.page_style` may be NULL, 0 or a style's id; NULL and 0 both say "from the folder". `mobile_style_id` is NOT NULL and holds 0.
