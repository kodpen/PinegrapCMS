---
name: import-page-picture-fits
description: Content import: a wide picture of an imported page fits a phone's screen, by the page editor's responsive picture setting (write_page.php)
module: importers
---

## Why does an imported page scroll sideways on a phone over a picture?
- The importer's picture had neither the image element's Responsive setting nor its class, so a picture of 1,200 px kept that width.
