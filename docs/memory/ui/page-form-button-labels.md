---
name: page-form-button-labels
description: Page form: an empty button label (cart, express order, order form, affiliate sign up) stays empty; the placeholder names the words the site prints, in the site's language
---

## What does an empty button label do?
- It stays empty on Create Page, Edit Page, the designer's Page Type pane and when the pages list changes a type; the site prints its own words, each site language its own.
- The placeholder names those words in the site's language, not the panel's: `pg_page_form_button_label_shown()` (Update Cart or "Update" with the page's word for the cart, Checkout, Continue, Sign Up).

## Which symptom did it fix?
- Opening a page filled an empty label with fixed English, and a new page got the panel language's words: the next save stored them, so a page in another language showed "Update Cart".

## What of labels stored before?
- They stay: a stored label may be the shop's own. Emptying the box and saving gives the site's words back.

Test: `tests/page_form_button_labels_test.php`.

Related: docs/memory/ui/page-shared-form.md, docs/memory/ui/page-form-count-defaults.md
