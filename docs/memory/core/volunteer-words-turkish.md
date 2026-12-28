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
- The Page Design Studio's volunteer parts (My Account's volunteering card, the list "Volunteer shifts of the member", their values in Bind Data) name the role layer and value with `Role (of a volunteer)`, in PHP and in the JavaScript twin (#21562). The studio's other "Role" is right as it is: the ARIA role of an element, and an actor's role in the theatre, film studio and wedding sections.
- `Roles` is "Görevler" and only the volunteer screens read it. A text for user roles needs its own key.
- Every pack has the two keys, or the Report's column of names reads as the call to join ("Ehrenamtlich helfen", "Devenir bénévole"): German "Ehrenamtliche Person" and "Rolle", Spanish "Voluntario" and "Rol", French "Bénévole" and "Rôle".
- Held by `tests/volunteer_words_test.php`.

## What is left?
- The role is "Rolle" and once "Aufgabe" in German, "rol" and "puesto" in Spanish. French says "rôle" everywhere.
- The museum template's two volunteer e-mails name the role line and its layer with the plain `Role`: "Rol".
