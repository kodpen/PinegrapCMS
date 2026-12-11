---
name: file-screens-ease-round
description: Ease round ER11 on Create File, Edit File, Edit Design File and Edit Theme: the first card is named by what it holds instead of "Main Informations"; posted field names pinned
---

## What stopped the job?
- The first card of all four screens read "Main Informations" ("Temel Bilgiler"), a name that says nothing of what it holds; on Edit File and Edit Design File it holds one field, the file name.

## How are the screens laid out now?
- Create File: "Name and description" (file name, file type, description), "File Content", then Summary and File Access Control in the status column.
- Edit File: "File name", the content and conversion cards, "Description"; status column unchanged.
- Edit Design File: "File name", "Description"; status column unchanged.
- Edit Theme: "Name and description" (name, description); Summary, "Activate Theme to Make it Live", File Access Control.
- The keys are the existing ones (`Name and description` "Ad ve açıklama", `File name` "Dosya adı"), used in the same sense; `Main Informations` stays for the other screens that still use it (add_page.php, product_builder.php, several `includes/forms/` files).

## What pins it?
- `tests/file_screens_field_names_test.php`: the set of field names each of the four forms and `includes/forms/design_file_form.php` posts, and the card names.

## What is left?
- Edit File and Edit Design File keep the name and the description in two cards; joining them would move the shared `pg_design_file_form_description_card()` (also used by Add File and Add Design File).
