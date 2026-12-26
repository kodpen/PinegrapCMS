---
name: visitors-large-site
description: Visitors and Content review on a site with 50,000 pages and 6.4 million hourly content rows: what took the time, how the visits are read, which index serves them
---

## Why were Visitors and Content review slow on a very large site?
- Visitors grouped `visitor_content_hourly` by date three times for one opening, each reading the rows of the period from the table. Content review joined the visits of every page to its rows and to its count.
