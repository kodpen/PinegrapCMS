---
name: legacy-own-files
description: A classic style's own stylesheets and scripts written with smart_cache() move with it to the Page Design Studio; how the dry run names a file the design will not load
module: legacy_to_designer, legacy_to_designer_plan
---

## Which files of a classic head move with the style?
- An `href` or `src` written as a cache helper call, `<?=smart_cache('x.css')?>` or `<?php echo smart_cache("x.css"); ?>`, is read as the file's plain address before the importer sees the code, so the file moves like any other File Manager file.
- Symptom it fixed: the importer left such an address out ("is not in the archive and was left out"), and a moved site lost its own look.
