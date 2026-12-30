---
name: submission-file-translation-texts
description: The texts of a picture that belongs to a submission (translation store, owner type file) are read by whoever may read the file, and leave the store when the file is deleted
module: translate
---

## Who reads the texts of a submission's file?
- Architect (2026-12-30): whoever may read the file. A file belongs to a submission when an answer names it (`form_data.file_id`).

## When do they leave the store?
- Architect (2026-12-30): when the file is deleted, alone, with its submission or by the privacy erase. A text something else uses stays, with its translations.
