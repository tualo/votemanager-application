# Kandidatenprofile im Backoffice bearbeiten

Dieser Leitfaden richtet sich an Mitarbeitende, die freigegebene Kandidatenprofile einsehen und pflegen. Die Prüfung und Entscheidung über Bewerbungen sowie die Konfiguration des Verfahrens liegen bei der dafür zuständigen Stelle.

## Woher kommt das Profil?

1. Die kandidierende Person meldet sich mit einem Bestätigungscode per E-Mail an. Beim ersten erfolgreichen Login entsteht ein **Entwurf (`-1`)**. Die Person kann ihn zwischenspeichern und später fortsetzen.
2. Mit **Einreichen** wechselt die Bewerbung auf **Eingereicht (`1`)**. Die Person kann das Bewerbungsformular dann nicht mehr ändern.
3. Die zuständige Stelle prüft die Bewerbung. Sie nimmt sie an (**`2`**) oder lehnt sie ab (**`3`**). Die Entscheidung wird per E-Mail an die Login-Adresse mitgeteilt. Nur bei Annahme kann die kandidierende Person ihr Profil im Profilportal ergänzen.
4. Solange die Kandidatur **Angenommen (`2`)** ist, kann die kandidierende Person ihr Profil pflegen. Die Sachbearbeitung kann parallel die für sie freigegebenen Felder im Backoffice bearbeiten. Nach der **Finalisierung (`100`)** ist das Profil in beiden Ansichten nicht mehr bearbeitbar. Eine finalisierte Kandidatur bleibt im Backoffice sichtbar, wenn der Status dafür freigegeben ist.

**Anfrage (`0`)** und **Zurückgezogen (`-2`)** sind zusätzliche Statusbezeichnungen. Sie sind keine Stationen des regulären Ablaufs und werden in der Standardkonfiguration nicht in der Profilübersicht der Sachbearbeitung angezeigt. **Abgelehnt (`3`)** kann in der Liste sichtbar sein, erlaubt aber keine Profilbearbeitung.

## Profil öffnen und ändern

1. Im Backoffice **Kandidaturen** öffnen. Nach der Login-E-Mail-Adresse suchen, den Eintrag auswählen und auf **Öffnen** klicken.
2. Status und Daten kontrollieren. Angezeigt werden nur die für das Backoffice freigegebenen Datensätze und Felder. Gesperrte Felder können nicht geändert werden.
3. Nur die erforderlichen Korrekturen vornehmen und **Speichern** wählen. Das normale Speichern ändert weder den Status noch die Login-E-Mail-Adresse. Wenn das System zwischenzeitliche Änderungen meldet, das Profil erneut öffnen, die Werte vergleichen und erst dann erneut speichern.
4. Das Kandidatenfoto kann angesehen und heruntergeladen werden. Ist ein Ausschnitt gespeichert, zeigt die Vorschau diesen und der Download liefert ihn als PNG; andernfalls steht das Original zur Verfügung. Mit zusätzlichem Foto-Recht kann das Foto bei angenommenen Kandidaturen hochgeladen, ersetzt und zugeschnitten werden. Beim Ersetzen muss der Ausschnitt neu gewählt werden.

## Zuständigkeiten und Rückfragen

- Fehlt ein Eintrag oder ist **Speichern** nicht verfügbar, zuerst den Status prüfen und dann die zuständige Administration oder Verfahrensleitung ansprechen. Nicht jede Kandidatur ist für diese Ansicht freigegeben.
- **Finalisieren** ist kein Speichern: Die Aktion setzt Status `100`, sperrt die Profilbearbeitung und versendet keine E-Mail. Nur ausführen, wenn sie zu den eigenen Aufgaben gehört; vorher alle Änderungen speichern. Die Aktion ist erst ab dem zentral festgelegten Datum möglich.
- **Nachricht an** sendet eine E-Mail an die Login-Adresse, ohne den Status zu ändern. **Nachrichten** öffnet bei entsprechender Berechtigung den passenden Posteingang. Beide Funktionen sind von der normalen Profilpflege zu unterscheiden.

**Hinweis zur Rollenvergabe:** Das vorhandene Schreibrecht für Kandidaturen umfasst auch **Finalisieren** und **Nachricht an**. Eine technische Rolle „nur Profilfelder bearbeiten“ bietet der aktuelle Editor nicht. Details stehen im [administrativen Leitfaden](prozess-administration.md).
