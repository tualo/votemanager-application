# Bewerbungen und Kandidaturen administrieren

Der Ablauf verbindet Bewerbungsportal, Backoffice und Profilportal. Die Anmeldung und Zuordnung erfolgen über die Login-E-Mail-Adresse. Bewerbung, Profil und Bildausschnitt verwenden denselben Datensatz in `vm_application`; die Fotodatei wird separat gespeichert.

## Status und Zuständigkeit

Die Sichtbarkeitsspalten zeigen die Vorgaben für neu angelegte Status in `vm_application_states`. Bestehende Mandanten können andere Freigaben haben.

| Status | Bedeutung und Vergabe | Backoffice **Bewerbungen** | Backoffice **Kandidaturen** |
|---|---|---|---|
| `-2` Zurückgezogen | Sonderstatus. Der reguläre Portal- und Backoffice-Ablauf bietet keine eigene Rückzugsaktion. | Nein | Nein |
| `-1` Entwurf | Wird beim ersten erfolgreichen Login für eine neue Bewerbung angelegt und durch **Entwurf** gespeichert. Die kandidierende Person kann weiterarbeiten. | Nein | Nein |
| `0` Anfrage | Datenbankvorgabe für neu eingefügte Datensätze ohne ausdrücklich gesetzten Status. Der reguläre OTP-Login legt neue Bewerbungen direkt als Entwurf an. | Nein | Nein |
| `1` Eingereicht | Wird durch **Einreichen** im Bewerbungsportal vergeben. Das Bewerbungsformular ist anschließend für die kandidierende Person gesperrt; die zuständige Stelle prüft und entscheidet. | Ja | Nein |
| `2` Angenommen | Wird durch **Annehmen** vergeben. Die kandidierende Person darf ihr Profil pflegen. Berechtigte Mitarbeitende können das Profil bearbeiten und finalisieren. | Nein | Ja |
| `3` Abgelehnt | Wird durch **Ablehnen** vergeben. Das Profilportal ist nicht freigegeben. In der Kandidaturenliste bleibt der Eintrag standardmäßig einsehbar, aber nicht bearbeitbar. | Nein | Ja |
| `100` Finalisiert | Wird durch **Finalisieren** aus Status `2` vergeben. Die Bearbeitung im Profilportal und im Backoffice ist gesperrt; ein freigegebener Eintrag bleibt im Backoffice einsehbar. | Nein | Ja |

## Ablauf im Betrieb

1. **Anmelden und Entwurf anlegen.** Die kandidierende Person fordert einen sechsstelligen Bestätigungscode an. Nach erfolgreicher Bestätigung wird bei Bedarf ein Entwurf angelegt. Ein erneuter Login überschreibt die vorhandene Bewerbung nicht.
2. **Einreichen (`-1` → `1`).** Die kandidierende Person füllt das Formular aus und reicht es ein. Nach dem Einreichen zeigt das Bewerbungsportal statt der Bearbeitungsmöglichkeit einen Sperrhinweis. Ein zwischengespeicherter Entwurf ist noch nicht zur Entscheidung eingereicht.
3. **Prüfen und entscheiden (`1` → `2` oder `3`).** In **Bewerbungen** den eingereichten Datensatz prüfen, erforderliche Korrekturen speichern und ihn bei Bedarf erneut öffnen. Danach **Annehmen** oder **Ablehnen** wählen und bestätigen. Nicht gespeicherte Editoränderungen gehen nicht in die Entscheidung ein. Das System versendet die Entscheidung an die Login-Adresse. Meldet der Versand einen Fehler, wird der Statuswechsel zurückgerollt. Bei einem Konflikt die Bewerbung neu öffnen und den aktuellen Stand prüfen.
4. **Profil pflegen (`2`).** Bei aktivierter Weiterleitung führt das Bewerbungsportal angenommene Personen zum Profilportal (Standard: `/profil`). Dort können sie Angaben ergänzen, ein Foto hochladen und den Bildausschnitt speichern. Mitarbeitende pflegen berechtigte Felder in **Kandidaturen**. Normales Speichern verändert den Status nicht. Foto und Ausschnitt können im Backoffice mit dem separaten Foto-Recht bearbeitet werden.
5. **Finalisieren (`2` → `100`).** Vorher das Profil fachlich prüfen und alle Änderungen speichern. **Finalisieren** und den Dialog bestätigen. Der Datenbanktrigger verhindert den Wechsel auf `100` vor dem in den Systemeinstellungen hinterlegten Datum **Finalisierungen ab dem** (`vm_application.finalized`). Die Finalisierung versendet keine E-Mail. Sie belegt keine Veröffentlichung: Der beschriebenen Aktion folgt hier keine automatische Veröffentlichung. Eine Wiedereröffnung ist im regulären Editorablauf nicht vorgesehen; Korrekturfälle an die Verfahrensleitung eskalieren.

## Mandantenkonfiguration und Berechtigungen

- **Statusfreigaben:** `use_in_form` steuert die Sichtbarkeit in **Bewerbungen**, `use_in_candidates_form` die Sichtbarkeit in **Kandidaturen**. Eine Freigabe gilt für alle Datensätze dieses Status im Mandanten. Sie vergibt keine Rolle und ändert nicht die zulässigen Statusübergänge.
- **Bewerbungen** (`#votemanager-application`): `votemanager-application.read` zum Einsehen, zusätzlich `votemanager-application.write` zum Speichern sowie zum Annehmen und Ablehnen freigegebener Bewerbungen im Status `1`. Die Feldfreigaben werden über `vm_application_fields` gepflegt.
- **Kandidaturen** (`#votemanager-candidates`): `votemanager-candidates.read` zum Einsehen und für den Fotodownload; zusätzlich `votemanager-candidates.write` zum Speichern, Finalisieren und Anschreiben. Speichern und Finalisieren setzen Status `2` voraus; **Nachricht an** kann auch bei anderen sichtbaren Status angeboten werden. Eine eigene Berechtigung nur für die Feldbearbeitung gibt es derzeit nicht. Für reine Profilpflege keine Bewerbungs-Schreibrechte und keine allgemeinen Tabellenrechte auf `vm_application` vergeben.
- **Felder:** In `vm_application_fields` und `vm_candidates_fields` werden die JSON-Schlüssel mit Bezeichnung, Typ, Sektion, Reihenfolge, Pflichtfeld sowie Sicht- und Bearbeitbarkeit konfiguriert. Für die Kandidaturen gibt es ein [optionales SQL mit Profilfeldern](../../votemanager-candidates/src/sql/seed_vm_candidates_fields.sql). Nicht freigegebene Felder und die Login-Adresse gehören nicht zum normalen Speichervorgang.
- **Kandidatenfoto:** Zusätzlich zu `votemanager-candidates.read` ist `votemanager-candidates.photo.write` zum Hochladen, Ersetzen und Zuschneiden nötig. Das normale Schreibrecht umfasst keine Fotoänderungen. Die Fotoaktionen sind nur für Status `2` verfügbar.
- **Kommunikation:** Mit Leserecht für `mail_inbox` führt **Nachrichten** zum gefilterten Posteingang. **Nachricht an** verschickt eine separate E-Mail und ändert den Status nicht. Entscheidungstexte liegen unter `vm/application/backoffice/decision/`, Kandidatur-Dialoge unter `vm/candidates/backoffice/` in `#pugtexts`.

## Umstellung und Kontrolle

Bei Bestandsmandanten die SQL-Upgrades und Pug-Installationen beider Pakete sowie die Backoffice-Kompilierung nach den jeweiligen [Bewerbungs-](../README.md) und [Kandidaturen-Installationshinweisen](../../votemanager-candidates/README.md) durchführen. Angepasste Templates vor einem `--force`-Import sichern und gezielt übernehmen. Altdaten aus `vm_candidate_profile` werden per Migration übernommen; alte Templates dürfen danach nicht mehr in diese Tabelle schreiben.

Mit einem Testdatensatz kontrollieren: OTP-Anmeldung → Entwurf → Einreichung → Entscheidung und E-Mail → Profil und Bildausschnitt → Finalisierung ab Stichtag. Mit einer eingeschränkten Rolle zusätzlich prüfen, welche Einträge, Felder und Aktionen tatsächlich sichtbar sind. Bei einer fehlenden Aktion zuerst Status, Freigabeflag, Rolle und bei der Finalisierung das eingestellte Datum prüfen.

Für die tägliche Profilpflege siehe [Leitfaden für die Sachbearbeitung](leitfaden-sachbearbeitung-profile.md).
