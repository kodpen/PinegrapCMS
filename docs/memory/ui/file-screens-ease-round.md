---
name: file-screens-ease-round
description: Ease rounds ER11 and ES7 on Create File, Edit File, Edit Design File and Edit Theme: the first card named by what it holds; name and description in one card; posted field names pinned
---

## What stopped the job?
- The first card of all four screens read "Main Informations" ("Temel Bilgiler"), a name that says nothing of what it holds; on Edit File and Edit Design File it holds one field, the file name.

## How are the screens laid out now?
- Create File: "Name and description" (file name, file type, description), "File Content", then Summary and File Access Control in the status column.
- Edit File: "Name and description" (file name, description), then the File Content and conversion cards; status column unchanged.
- Edit Design File: "Name and description"; status column unchanged. Retired in FS4 (`edit-design-file-retired.md`).
- The joined card is the shared `pg_design_file_form_description_card()` given the name (`design-file-shared-form.md`); Add File and Add Design File pass none and keep their Description card.
- Edit Theme: "Name and description" (name, description); Summary, "Activate Theme to Make it Live", File Access Control.
- The keys are the existing ones (`Name and description` "Ad ve açıklama"), used in the same sense. The six other forms that still used `Main Informations` were renamed by ES1 (`main-informations-cards-ease-round.md`).

## What pins it?
- `tests/file_screens_field_names_test.php`: the set of field names each of the four forms and `includes/forms/design_file_form.php` posts, the names the joined card renders (`name`, `description`), and the card names; Edit File and Edit Design File left the pin when they were retired (`ui/edit-file-retired.md`, `ui/edit-design-file-retired.md`).

## What changed in the second round (ES7)?
- The name and the description, two cards since ER11, are one card on both edit screens; on Edit File the description now stands above the code editor, not below it.
