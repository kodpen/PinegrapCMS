---
name: page-cache-form-values
description: How a page with a marked form can be kept by the page cache: the setting page_cache_forms, the mark data-pg-values, form_values.php that hands out the token at the first touch, the way without scripts
---

## How does a page with a form come from the page cache?
- A form its renderer marks (`data-pg-values`) loses its token in the kept copy; `form_values.php` hands the visitor's own token out when the form is touched.
- No form is marked yet, and with the `config_text` row `page_cache_forms` empty a page is drawn and kept as before.
