# 08 – Rebuild-Plan (Block-Freigabe)

> Stand: 2026-12-17. Alter Stand archiviert im Branch `archive/phase-1`.

## Arbeitsweise

1. Block im Arbeitsverzeichnis schreiben (**nicht committen**).
2. Frischen Review-Agenten (leerer Kontext) den Diff prüfen lassen; Befunde
   beheben und nachprüfen lassen, bis er zufrieden ist.
3. Inhalte zusätzlich von **zwei unabhängigen Agenten** fachlich prüfen lassen
   (nur neue/geänderte Inhalte; bereits geprüfte unveränderte Inhalte nicht erneut).
4. Diff im Chat zeigen – erst jetzt geht der Block an Gerde zur Freigabe.
5. Nach Freigabe: Branch, Commit, Push, Pull Request (`gh pr create`), Merge.

## Blöcke

| # | Inhalt | Status |
|---|---|---|
| 1 | User-Entity + Repository + Migration + Security-Provider | freigegeben (gemergt) |
| 2 | Registrierung + E-Mail-Verifizierung (signierter Link) | freigegeben (gemergt) |
| 3 | Login/Logout + Layout/Navigation + Throttling | freigegeben (gemergt) |
| 4 | Passwort-Reset | freigegeben (gemergt) |
| 4b | i18n (EN/DE, Standard EN) + englische Routen | freigegeben (gemergt) |
| 5 | Inhaltsmodell: Profession/Topic/Lesson + Migration | freigegeben (gemergt) |
| 6 | Markdown-Rendering + Lernseiten (`/learn`) | freigegeben (gemergt) |
| 7 | YAML-Import + Publish-Command (Review dokumentiert) | freigegeben (gemergt) |
| 8 | Daily Fact (`docs/07-daily-facts.md`) | freigegeben (gemergt, PR #1) |
| 9 | Dark Mode + Demo-Seed + Quick-Login (dev/test) | freigegeben (gemergt, PR #3) |
| 10 | Admin-/Workflow-UI (Phase 1e) | freigegeben (gemergt) |
| 11 | Übungsmodell & MC-Scoring (Phase 1c Backend) | freigegeben (gemergt) |
| 12 | Übungsimport & Review-Veröffentlichung | freigegeben (gemergt) |
| 13 | Quiz-UI & serverseitige Auswertung | freigegeben (gemergt) |
| 14 | Fortschritt & Übungspool | freigegeben (gemergt) |
| 15 | Admin-Aufgaben-Editor | freigegeben (gemergt) |
| 16 | Phase 1f – Rechtliches & Live-Bereitschaft | freigegeben (gemergt, PR #4) |
| 17 | Gruppen & verwaltete Accounts (Phase 2a) | freigegeben (gemergt) |
| 18 | Einladungen per Arbeits-E-Mail (Phase 2b) | freigegeben (gemergt) |
| 19 | Gruppen-Fortschrittsübersicht | freigegeben (gemergt) |
| 20 | Upload-Eingang (privater Datei-Upload) | freigegeben (gemergt) |
| 21 | Admin-Upload-Übersicht/Review & Aufgaben aus Uploads | freigegeben (gemergt) |
| 22 | Freitext-Aufgaben (Musterlösung, Selbstbewertung) | freigegeben (gemergt) |
| 23 | Karteikarten-Aufgaben | freigegeben (gemergt, PR #11) |

Reihenfolge änderbar – auf Zuruf.

**Block 10 – Scope:** Admin-/Workflow-UI für die im Rebuild vorhandenen
Inhaltstypen (Profession, Topic, Lesson, DailyFact). Der Exercise-/Optionen-Editor
aus dem historischen 1e-Konzept folgt, sobald das Übungsmodell existiert.

**Block 11 – Scope:** Backend-Basis für Übungen: Entities `Exercise`,
`ExerciseOption`, `Attempt` + Enums, Migration, Repositories, `ExerciseVoter`
und `McScoringService` (Single/Multiple Choice, Teilpunkte, `passed` = 100).
Noch ohne UI, Import oder Fortschrittsseite; diese folgen in Blöcken 12–15.

**Block 12 – Scope:** YAML-Import unterstützt optionale `exercises` je Lektion
(`slug` eindeutig je Thema, `type`, `difficulty`, `question`, `explanation`,
`options`), idempotent inklusive Options-Sync; neue/geänderte Aufgaben sind
`submitted`/`ai`. Veröffentlichte Übungen bleiben bei Änderungen live; die
Änderung wird als `ExerciseRevision` vorgemerkt und erst nach bestätigtem
`app:exercises:publish` ausgetauscht (optional `--slug=<neu>`). `reject` behält
die alte Version, `history` zeigt Versionen, `revert` legt eine alte
veröffentlichte Version erneut vor, `promote` macht aus einer ausstehenden
Änderung eine neue Aufgabe (Original bleibt unverändert). Noch ohne
Quiz-UI/Admin-Editor; LF5-Übungsinhalte folgen als eigener Inhaltsschritt mit
Zwei-Agenten-Prüfung.

**Block 13 – Scope:** Quiz-UI unter
`/learn/{profession}/{topic}/{lesson}/exercises/{exercise}` (nur eingeloggt,
nur veröffentlichte Aufgaben): Antwortformular (Single-/Multiple-Choice,
Symfony Form + CSRF), serverseitige Auswertung über `McScoringService`,
`Attempt`-Speicherung, Ergebnisanzeige mit Score/Erklärung und „Nochmal
versuchen“; die Lernseite listet veröffentlichte Übungen. LF5-Übungsinhalte
und Admin-Editor/Fortschrittsseite folgen in eigenen Schritten.

**Block 14 – Scope:** `ProgressService` aggregiert die eigenen `Attempt`s eines
Nutzers (Anzahl, Bestscore, bestanden = mind. ein Versuch bestanden) für
veröffentlichte Übungen in veröffentlichten Lektionen; `/progress` zeigt je
Thema gesamt/bearbeitet/bestanden/offen sowie Aufgabenstatus; Lernseite und
`/progress` blenden bestandene Übungen im Übungspool standardmäßig aus
(`?show_passed=1` zeigt sie wieder) und zeigen bearbeitet/bestanden/offen am
Aufgabenlink. Noch ohne Admin-Aufgaben-Editor; nur eigene Fortschrittsdaten.

**Block 15 – Scope:** Admin-Aufgaben-Editor unter `/admin/exercises` (nur
`ROLE_MODERATOR`/`ROLE_ADMIN`): Liste mit Statusfilter, Lektion/Thema-Spalte,
abgekürzter Quelle (`M`/`KI` mit Tooltip/Screenreader-Label), getrennten
Buttons für Bearbeiten und History und mehr Abstand/Kartenlayout; eigene
History-Seite `/admin/exercises/{id}/history` (übersichtliche Versionskarten
mit Frage, Review getrennt nach Person und Grund, Revert, `-` ohne Aktion,
ohne Bearbeitungsformular); Ursprung bei Promote auf beiden History-Seiten als
Vermerk verlinkt (`Exercise.sourceExercise`, Quell-Übung zeigt neue Übung);
Markdown-Hilfetext unter Textfeldern;
durchgängig farblich getrennte Formularbereiche (Meta blau, Inhalt violett,
Optionen amber) und farbige Status-Badges; Bestätigungsdialog vor dem
Veröffentlichen; Anlegen als menschlicher Entwurf inkl. Antwortoptionen
(hinzufügen/entfernen per Stimulus; danach zurück zur Übersicht;
Slug-/Lektionsfehler inline am Feld), Bearbeiten; Slug-Umlaute `ä/ö/ü/ß`
erlaubt; Workflow einreichen/veröffentlichen/ablehnen (Begründung Pflicht);
Änderungen an veröffentlichten Übungen werden als ausstehende Revision
vorgemerkt (Live-Version bleibt sichtbar); ausstehende Änderungen können
veröffentlicht oder abgelehnt werden; frühere veröffentlichte Versionen lassen
sich als ausstehende Änderung wiederherstellen oder als neue Übung anlegen;
Thema veröffentlichter Übungen ist gesperrt, die Lektion kann geändert
werden und wird sofort übernommen (ohne Revision); alle
Workflow-Aktionen mit CSRF-Schutz. `app:demo:seed` legt (nur dev/test) für
jedes Szenario ein Beispiel an. Noch ohne Dashboard-Zähler für Übungen.

**Block 16 – Scope:** Rechtliches & Live-Bereitschaft (Vorbereitung): Seiten
`/imprint`, `/privacy`, `/terms` (DE/EN) mit Footer-Links und konfigurierbaren
Betreiberdaten (`LEGAL_OPERATOR_NAME`, `LEGAL_OPERATOR_ADDRESS`,
`LEGAL_CONTACT_EMAIL`, `LEGAL_OPERATOR_PHONE`, `LEGAL_OPERATOR_DETAILS`,
`LEGAL_HOSTING_PROVIDER`, `LEGAL_MAIL_PROVIDER`; echte Angaben + EU-Hoster/AVV
vor öffentlichem Livegang); Pflicht-Checkbox Nutzungsbedingungen/Datenschutz
bei Registrierung; Security-Header inkl. CSP-Nonce pro Request (auch
`style-src`), HSTS in Prod, kein Drittanbieter-Importmap-Polyfill,
X-Content-Type-Options, Referrer-Policy, X-Frame-Options, Permissions-Policy;
eigene 404/429/500-Fehlerseiten ohne technische Details; Prod-Smoke-Test
(`APP_ENV=prod APP_DEBUG=0`); Backup-/Restore-Konzept mit verschlüsselten
DB-Dumps (`docs/09-backup.md`, `scripts/backup-db.sh`, `scripts/restore-db.sh`).
Deploy/Hoster-/AVV-Entscheidung bleibt bei Gerde (Deployer-Setup danach).

**Block 17 – Scope:** Start Phase 2 (Gruppen & verwaltete Accounts, Modus A):
`LearningGroup` (Name, Art Schule/Betrieb, optionales Schuljahr, Manager,
archivierbar) und `User`-Erweiterungen (`username`, `managedBy`,
`learningGroup`, `mustChangePassword`, `initialPasswordShownAt`, `active`,
E-Mail nullable); Login per E-Mail oder Benutzername; Rolle
`ROLE_GROUP_MANAGER` + Voter; UI `/groups` für eigene Gruppen und verwaltete
Konten (Benutzername aus Anzeigename, zufälliges Einmal-Passwort nur einmal
sichtbar, nur Hash gespeichert, Reset und Deaktivieren/Reaktivieren durch den
Manager); `/account/password` mit erzwungenem Passwortwechsel beim ersten
Login; `app:user:promote`; Demo-Lehrer-Konto + Demo-Gruppe. Noch ohne
Einladungen per Arbeits-E-Mail (Modus B), Fortschrittsübersicht und Uploads;
echte Nutzung mit Minderjährigen erst nach Klärung der Rechtsgrundlage
(Regel 37).

**Nächste Phasen:** Phase 2 (Gruppen/Uploads) und Phase 3 (Community/Prüfung/PWA)
werden nach Abschluss der Phase-1-Blöcke ebenfalls kleinschrittig geplant.

**Block 18 – Scope:** Einladungen per Arbeits-E-Mail (Modus B): `Invite`
(E-Mail, optional Anzeigename/Gruppe, einladende Person, SHA-256-Token-Hash,
7 Tage Ablauf, Status, angenommen-Zeitpunkt), `InviteStatus`,
`InviteService` (Versand + Annahme), `InviteVoter`; Rate-Limit 20/Std. pro
Manager; öffentliche Annahme `/invite/{token}` mit Passwortregel und
Pflicht-Checkbox Nutzungsbedingungen/Datenschutz, markiert E-Mail als
verifiziert und ordnet optional die Gruppe zu; offene Einladungen und
Widerruf unter `/groups`/Gruppendetail; Fehlermeldungen für ungültig,
abgelaufen, widerrufen, bereits angenommen, E-Mail bereits registriert.
Angenommene Einladungen erscheinen als Gruppenmitglieder; noch ohne
Fortschrittsübersicht und Uploads.

**Block 19 – Scope:** Gruppen-Fortschrittsübersicht auf `/groups/{id}` (nur
Manager/Admin): `GroupProgressService`/`MemberProgress` aggregieren je Mitglied
Versuche, bearbeitet, bestanden, offen (Pool = veröffentlichte Übungen in
veröffentlichten Lektionen aktiver Berufe) und letzte Aktivität (Versuch oder
Login); Anzeige bei den Mitgliedern, Hinweis „nur Lernfortschritt, keine
weiteren Profildaten“; Datenschutzerklärung `data_learning` entsprechend
ergänzt. Noch ohne Uploads.

**Block 20 – Scope:** Privater Upload-Eingang: `Upload`-Entity +
`UploadStatus`, Migration; `UploadStorage` (`var/uploads/`, UUID-Dateinamen,
außerhalb Webroot), `UploadSanitizer` (JPEG EXIF/Kommentare, PNG Text-/EXIF-
Chunks, WebP EXIF/XMP, PDF unverändert), `UploadService` (Rechtebestätigung,
MIME + Endung nur JPG/PNG/WebP/PDF, max. 10 MB, Kontingent 20 aktive Uploads,
Originalname bereinigt), `UploadVoter` (Uploader, Moderatoren, Gruppen-Manager,
Admins); UI `/uploads` (eigene Uploads mit Status) und `/uploads/new`
(Formular mit Rechte-Checkbox/Hinweis „Namen schwärzen“), Rate-Limit `uploads`
20/Std. pro Nutzer, Download nur als Attachment über `/uploads/{id}/file`;
Datenschutzerklärung `data_uploads`; noch ohne Moderations-Queue/Sortierung und
Aufgaben-Erstellung aus Uploads.

**Block 21 – Scope:** Admin-Upload-Übersicht und Review: `/admin/uploads` (nur
Moderatoren, Gruppen-Manager, Admins) mit Statusfilter und Detailseite
`/admin/uploads/{id}`; Download weiter nur als Attachment; manuelle
Kategorisierung nach Beruf/Thema und Zuweisung an aktive Mitarbeitende;
Workflow `new → in_review → rejected/archived` (Ablehnungsgrund Pflicht,
Uploader sieht Status/Grund unter `/uploads`), `converted` automatisch bei
Veröffentlichung einer aus dem Upload erstellten Aufgabe (UI und CLI);
„Aufgabe aus Upload erstellen“ öffnet `/admin/exercises/new?upload={id}` mit
vorbefülltem Thema und Bezug `Exercise.createdFromUpload`; Herkunft in
Übungsliste/Bearbeiten/History verlinkt; Inline-Vorschau
`/uploads/{id}/preview` für JPG/PNG/WebP/PDF (Bilder per „Vorschau“-Button im
Modal oder gestalteter Ansicht `/uploads/{id}/view` im neuen Tab, PDFs in
neuem Tab, Download bleibt Attachment); alle Aktionen CSRF-geschützt; ohne
Dashboard-Zähler und ohne KI-Verarbeitung.

**Block 22 – Scope:** Freitext-Aufgaben: `ExerciseType::Freetext`,
`sampleSolutionMarkdown` auf `Exercise` und `ExerciseRevision` (Migration);
Admin-Editor mit Pflicht-Musterlösung (Optionen nur für MC); YAML-Import
`type: freetext` + `sampleSolution`; Quiz-UI mit Textantwort, Musterlösung und
Erklärung erst nach Abgabe, Selbstbewertung richtig/falsch (100/0) mit
CSRF-geschützter Route; Fortschritt/Historie analog MC; noch ohne Karteikarten.

**Block 23 – Scope:** Karteikarten-Aufgaben: `ExerciseType::Flashcard` mit
Vorderseite = `questionMarkdown` und Rückseite = `explanationMarkdown` (keine
neuen Spalten); Admin-Editor und YAML-Import (`type: flashcard`, ohne Optionen/
Musterlösung); Quiz-UI: Vorderseite, Rückseite erst per „Rückseite anzeigen“
(`?reveal=1`), danach Selbstbewertung gewusst/nicht gewusst (100/0) über
CSRF-geschützte Route; Fortschritt/Historie analog; alte Versuche nach
Typwechsel werden ignoriert; noch ohne Spaced Repetition.
