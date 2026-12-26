---
name: volunteer-words-turkish
description: The Turkish words of the volunteer screens: a role is "Görev", a volunteer is "Gönüllü"; the keys "Role (of a volunteer)" and "Volunteer (a person)" beside the shared Role and Volunteer
module: volunteer_programme_setup, volunteer_report
---

## What are a role and a volunteer called in Turkish?
- A volunteer's role is "Görev" in every text of a programme: Set-up, Shifts, Report and its Excel file, and the charity template's volunteer page. A volunteer in a column is "Gönüllü".
- Before #21024 Set-up said "Görevler" over a field "Rol", Shifts said "rol", and the Report's column of names read "Gönüllü Ol".

## Which keys do they read?
- `Role` is a user's role ("Rol") and `Volunteer` the design templates' call to join ("Gönüllü Ol"). The volunteer screens and a flow's shift fields read `Role (of a volunteer)` and `Volunteer (a person)` with `if_known`, else the plain word ([[panel-shared-keys-same-english]]). The English on screen stays "Role" and "Volunteer".
- `Roles` is "Görevler" and only the volunteer screens read it. A text for user roles needs its own key.
- Held by `tests/volunteer_words_test.php`.

## What is left?
- The two keys are only in Turkish, so the other packs show the plain word: the Report's column of names reads "Ehrenamtlich helfen" in German and "Devenir bénévole" in French.
- The role is "Rolle" and once "Aufgabe" in German, "rol" and "puesto" in Spanish. French says "rôle" everywhere.
- The visual designer names the role layer and value of the volunteer widgets with the plain `Role`, in PHP and in its JavaScript twin: "Rol".
