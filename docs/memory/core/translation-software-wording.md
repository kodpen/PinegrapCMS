---
name: translation-software-wording
description: How a text without a translation on a translated page is told from the software's own wording (lang() in a widget), in which order the store and the wording are asked, and what each costs
module: translate
---

## When is the question asked?
- `pg_tr_render_text()` finds no translation: a text the site has not translated yet counts as missing (`visitors/translation-index-verdict.md`), a wording a widget wrote with `lang()` does not. `pg_tr_render_software_text()` tells them apart.
- The store is asked first: a text it has in use for anything but the interface (`translation_uses.owner_type <> 'ui'`) is the site's, whatever it reads, and the software's wording is not loaded.

Related: docs/memory/visitors/translation-index-verdict.md, docs/memory/core/language-added-later-hunt.md, docs/memory/core/lang-compiled-cache.md
