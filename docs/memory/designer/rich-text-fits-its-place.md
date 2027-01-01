---
name: rich-text-fits-its-place
description: A wide picture, video, table or long word inside a rich text stays inside a phone's screen: marked data-pg-fit where printed, rules in the head's layer pg-fit; which places, heights, what is left
---

## Why did a page scroll sideways on a phone over a picture in a text?
- A picture typed or brought over with `width="1600"` kept that width: neither Bootstrap 5 nor the site's stylesheets limit a picture without a class, and the visitor's filter takes off the `max-width:100%` the editor writes ([[rich-text-profiles]]).
