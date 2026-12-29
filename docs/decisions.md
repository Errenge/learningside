# Entscheidungsprotokoll

Append-only: Einträge werden bei späteren Korrekturen ergänzt/markiert, nicht stillschweigend überschrieben.

## 2026-12-28 – Übungsblöcke/Zufallsreihenfolge gegen Wiederholung bis 100 %

- **Entscheidung (vorgemerkt):** Für Lehrer/Ausbilder soll es später Übungsblöcke
  bzw. Zuweisungen geben, bei denen eine Reihe von Aufgaben als Block bearbeitet
  wird; Reihenfolge/Aufgabenauswahl sollen zufällig sein bzw. verhindern, dass
  Azubis eine Aufgabe einfach beliebig oft wiederholen, bis sie 100 % erreicht
  haben. Noch nicht in Phase 1 umsetzen, sondern vor Phase 2/3 konzeptionell
  ausarbeiten.
- **Kontext/Grund:** Aktuell kann eine Aufgabe beliebig oft direkt hintereinander
  bearbeitet werden, bis der Bestscore 100 % ist. Bei Lehreraufträgen lädt das
  zum „Sich-selbst-Betrügen“ ein, auch wenn es nur den eigenen Lernfortschritt
  betrifft.
- **Alternativen:** Versuchslimit pro Aufgabe, Cooldown/Sperrzeit, Aufgabenpool
  mit zufälliger Auswahl, feste Blöcke mit zufälliger Reihenfolge.
- **Konsequenzen:** Die Phase-1-Regel „passed = mindestens ein Versuch mit 100 %“
  bleibt unverändert. Spätere Übungsblöcke/Zuweisungen brauchen neue Entities
  und Workflow (z. B. Assignment/ExerciseBlock) sowie eine Entscheidung zu
  Versuchslimits/Wiederholungen.

## 2026-12-28 – Admin-Aufgaben-Editor: Feedback zu Anlegen, History und Demo-Szenarien

- **Entscheidung:**
  - Nach dem Anlegen einer Übung wird zurück zur **Übungsübersicht**
    (`/admin/exercises`) geleitet, wo die neue Übung sichtbar ist; Fehler wie
    doppelter Slug oder Lektion passt nicht zum Thema erscheinen direkt am
    Formularfeld.
  - Die **Versionshistorie** ist in der Übersicht verlinkt und im Editor über
    einen `+`-Button aufklappbar (`?history=1` öffnet sie direkt).
  - `app:demo:seed` (nur dev/test) legt **für jedes Übungs-Szenario ein Beispiel**
    unter LF5 an (Slugs `demo-*`, inkl. Entwurf, eingereicht, veröffentlicht,
    ausstehende/abgelehnte Änderung, Historie/Revert, Promote, Slug-Änderung)
    und setzt nur diese Demo-Übungen bei jedem Lauf zurück.
- **Kontext/Grund:** Beim Testen war ein doppelter Slug nicht sichtbar genug
  (nur Flash-Meldung), der Anlegen-Button wirkte ohne sichtbare Folge, History
  war nicht auf Anhieb auffindbar und es fehlten reproduzierbare Beispiele für
  alle Workflow-/Revisionszustände.
- **Alternativen:** Flash-Meldungen beibehalten, separate Demo-Daten manuell
  pflegen, History dauerhaft ausgeklappt anzeigen.
- **Konsequenzen:** Formular-Validierung nutzt Inline-Fehler (HTTP 422),
  `DemoExerciseSeeder` ist Bestandteil von `app:demo:seed` (Environment-Guard
  auch im Seeder selbst); Demo-Beispiele bleiben reine dev/test-Daten und
  werden nie in Produktion angelegt.

## 2026-12-28 – Admin-Aufgaben-Editor: Übersicht/Formular lesbarer gestalten

- **Entscheidung (löst die History-Toggle-Idee aus dem vorherigen Eintrag ab):**
  - **Eigene History-Seite** `/admin/exercises/{id}/history` statt History im
    Bearbeiten-Fenster; in der Übersicht sind **Bearbeiten** und **History**
    getrennte Buttons. Die History-Seite zeigt nur Kurzinfo, Versionsliste
    (inkl. Fragenvorschau), Review-Notizen und Revert – kein Bearbeitungsformular.
  - **Formularbereiche farblich getrennt** (Zuordnung/Einstellungen, Inhalt,
    Antwortoptionen) in Neu- und Bearbeiten-Ansicht.
  - **Übersicht:** Spalte „Lektion / Thema“ mit Lektion als Hauptinfo und Thema
    darunter (statt nur des überall gleichen Themas); Quelle abgekürzt als
    `M`/`KI` mit vollem Text als Tooltip/ARIA-Label; dezente Zebra-Zeilen.
- **Kontext/Grund:** Gerdes Feedback: History im Editor war zu informationsdicht
  und erschlagend, Links wirkten nicht wie Buttons, die lange Themenbezeichnung
  war überall identisch und die Quelle nahm zu viel Platz ein.
- **Alternativen:** History als Modal/Drawer, weiterhin Toggle im Editor,
  ausgeschriebene Quelle.
- **Konsequenzen:** Eigene Route/Template `app_admin_exercise_history`;
  Revert leitet zurück zur History-Seite; `?history=1` entfällt. Die
  Duplikatsprüfung beim Anlegen bleibt bestehen (Slug-Eindeutigkeit je Thema,
  wie DB-Constraint); die Upsert-Logik „gleicher Slug aktualisiert bestehende
  Übung“ gilt nur für den YAML-Import (`app:content:import`), nicht fürs
  manuelle Anlegen.


## 2026-12-28 - Laufzeitumgebung auf gerd-server umgezogen

- **Entscheidung:** Die Docker-Laufzeit (`php`, `nginx`, `db`, `mailpit`) läuft ab sofort auf dem neuen Server `gerd-server` (Ubuntu Server 24.04.5 LTS, Docker, Tailscale, LAN `192.168.178.188`) statt auf dem Windows-Haupt-PC. Der lokale Ordner `C:\Users\Gerde\Desktop\Projekte\LearningSide` bleibt Arbeits-/Quellkopie; die Server-Kopie unter `/home/gerd-server/projects/LearningSide` wird per `C:\Users\Gerde\Desktop\Server-Setup\sync-project.ps1 -Project LearningSide` synchronisiert. DB-Daten liegen nur noch auf dem Server (Dump vom lokalen Docker übernommen); Docker Desktop auf dem Haupt-PC wurde entfernt.
- **Kontext/Grund:** Der Mini-PC wurde als Server für Docker + Tailscale eingerichtet; die Projekte sollen dort laufen und Platz auf dem vollen C:-Laufwerk des Haupt-PCs sparen.
- **Alternativen:** Weiter lokal auf dem Haupt-PC entwickeln und betreiben (verworfen: C: voll, Server soll genutzt werden); Projekte direkt auf dem Server bearbeiten (verworfen: Agents arbeiten auf dem Haupt-PC an lokalen Ordnern).
- **Konsequenzen:** Web im Heimnetz unter <http://192.168.178.188:8080> (Override-Bindings, DB/Mailpit nur lokal); Codeänderungen vor Server-Tests syncen; globale Server-Doku `C:\Users\Gerde\.config\opencode\SERVER.de.md`. Commits/Pushes weiter nur nach Freigabe.


## 2026-12-28 - Nachtrag: Lokale Ordner auf D:, Tailscale auf dem Haupt-PC

- **Nachtrag (spätere Ergänzung):** Die lokalen Arbeitskopien liegen jetzt unter `D:\Projekte\<Projekt>` (verschoben von `C:\Users\Gerde\Desktop\Projekte`; der alte Pfad ist eine Verzeichnis-Junction auf `D:\Projekte`). Der Haupt-PC hat Tailscale installiert (`D:\Tailscale`, Gerät `gerds-pc`, `100.83.180.114`); die Web-App ist zusätzlich unter <http://100.73.196.108:8080> erreichbar. `sync-project.ps1` nutzt `D:\Projekte`.

## 2026-12-29 – Admin-UI: Bestätigungen, Farben/Status, Slug-Umlaute, History-Details

- **Entscheidung:**
  - **Bestätigungsabfrage** vor dem Veröffentlichen (ausstehende Übungsänderung, Übung, Lektion, Fakt) per Browser-`confirm` (Stimulus-Controller `confirm`, übersetzte Meldung).
  - **Status-Badges farbig durchs ganze Projekt** (`_status_badge.html.twig`): Entwurf grau, Eingereicht blau, In Prüfung indigo, Veröffentlicht grün, Abgelehnt rot, Gemeldet amber, Archiviert violett.
  - **Formularbereiche farblich vereinheitlicht** (`form-section--meta` blau, `--content` violett, `--options` amber; Auth-Formulare blau) für alle Admin- und Auth-Formulare.
  - **Übungs-Slug erlaubt deutsche Umlaute** (`ä`, `ö`, `ü`, `ß`, Kleinbuchstaben) beim Anlegen, Bearbeiten und Promote; Route akzeptiert Unicode-Slugs.
  - **History-Seite:** bei nicht möglicher Aktion steht `-`; die Lektionsauswahl im Editor zeigt bei gesperrtem Thema nur den Lektionstitel (ohne doppeltes Thema); Zurück-Links sind Buttons; die Übungsübersicht hat mehr Abstand/Karten-Layout und Buttons nebeneinander.
- **Kontext/Grund:** Gerdes Feedback zur Lesbarkeit/Übersichtlichkeit und zur versehentlichen Veröffentlichung; Status und Feldarten sollen auf einen Blick erkennbar sein; deutsche Slugs werden bei manueller Pflege verwendet.
- **Alternativen:** Keine Bestätigung (schneller, aber fehleranfällig), nur Statusfarben in der Übungsliste, Slug-Umlaute automatisch transliterieren (`ae/oe/ue/ss`).
- **Konsequenzen:** Gemeinsame CSS-Klassen/Macro zentralisieren Farben und Status. Slug-Validierung akzeptiert `[a-z0-9äöüß]` + Bindestriche (max. 120 Zeichen); Import/YAML-Slugs bleiben unverändert streng ASCII. Upload-Import (Phase 2) hat weiterhin keinen Slug – er entsteht erst beim manuellen Anlegen einer Übung aus einem Upload.

## 2026-12-29 – History-Karten, Herkunft bei Promote, Markdown-Hilfe

- **Entscheidung:**
  - **History-Seite** als gestapelte Versionskarten statt enger Tabelle (kein horizontaler Scroll): pro Version Version/Status/Slug, Frage, Aktion (Revert oder `-`), Review getrennt in „Geprüft von …“ und „Grund/Notiz“ (Ablehnungsgrund rot, Archiv-Hinweis neutral).
  - **Ursprung bei Promote:** Neue Übung speichert die Quell-Übung (`Exercise.sourceExercise`, FK `source_exercise_id`, Migration `Version20261229120000`, `ON DELETE SET NULL`) und zeigt sie als Link in Übersicht, Editor und History.
  - **Markdown-Hilfe:** Labels ohne „(Markdown)“ (Frage, Erklärung, Inhalt); darunter ein kurzer Hilfetext, was Markdown bedeutet (fett/kursiv/Listen/Code).
- **Kontext/Grund:** Gerdes Feedback: History-Tabelle war zu eng und musste horizontal gescrollt werden; Review-Person und -Grund standen gequetscht in einer Spalte; bei Promote fehlte die Rückverfolgung; „Markdown“ war unklar.
- **Alternativen:** Modal für Review-Details, Herkunft nur als Text in `reviewNote`, Markdown-Begriff ganz entfernen.
- **Konsequenzen:** History-Seite ist auch mobil lesbar; bestehende promotete Übungen vor dieser Änderung haben keinen Ursprung (Demo-Daten werden per `app:demo:seed` neu erzeugt); Markdown bleibt als einfaches Textformat erhalten und wird erklärt.

## 2026-12-29 – Ursprung-Vermerk auf beiden History-Seiten

- **Entscheidung:** Der Ursprung einer per Promote erstellten Übung wird auf **beiden** History-Seiten als hervorgehobener Vermerk mit Link angezeigt: in der neuen Übung „Ursprung: entstanden aus [Quell-Übung]“, in der Quell-Übung „Daraus erstellte neue Übung: [neue Übung]“. Die Quell-Übung ermittelt ihre erzeugten Übungen über `ExerciseRepository::findDerivedFrom()`.
- **Kontext/Grund:** Gerdes Wunsch, die Herkunft nicht nur im Editor/der Übersicht, sondern direkt in der History nachvollziehbar zu machen – auf beiden Seiten der Abspaltung.
- **Alternativen:** Nur im `reviewNote` der archivierten Revision (schlecht lesbar/englisch), nur einseitig in der neuen Übung.
- **Konsequenzen:** History-Seiten verlinken sich gegenseitig; kein Schemawechsel nötig.
