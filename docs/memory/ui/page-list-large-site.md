---
name: page-list-large-site
description: The Pages list on a site with 50,000 pages and two years of visits: how the visits behind Impact are read, the figures on MariaDB and MySQL, what takes the time that is left
module: page_list
---

## Why was the Pages list slow on a site with very many pages and visits?
- Every read of the list joined the visits of all pages over the Impact window (`pg_seo_traffic_join()`), to print 100 rows. The rows of a batch need the visits of their own pages only.
