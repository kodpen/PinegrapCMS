---
name: form-list-search-choices
description: Which names the designer's "Searchable fields" of a form data list offers beside the form's fields, where the choices come from, and what a switch leaves in search_fields
---

## Which names does "Searchable fields" offer?
- The form's fields and the columns of the record the list's search can read (reference code, record number, sender, order number). The names come from the server's one reader (`includes/fn/widgets_list_search.php`), never from a list typed in the script.

## What does switching one of them change?
- That one name. Every other name of `search_fields` stays, also one the screen has no switch for.
