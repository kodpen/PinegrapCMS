---
name: page-clicks-by-record
description: Clicks and scroll depth counted by record (a collection's record, a product, a product group) beside the page: item_type and item_id of page_click_daily, the signed tag, the bounds
module: page_clicks
---

## Which record is counted?
- The one the page reports with `pg_track_content()`; the first report wins (`visitors-content.md`).
