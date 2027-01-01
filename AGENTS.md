# AGENTS.md – LearningSide (projektspezifische Regeln)

Dies ist die einzige projekt-spezifische Agent-Regeldatei für LearningSide.
Die globalen Standard-Regeln (`~/.config/opencode/AGENTS.md`) gelten zusätzlich
als Default; bei Widerspruch gelten diese projektspezifischen Regeln.

## Projekt

- **LearningSide** – öffentliche Lernplattform für Auszubildende (Start:
  Fachinformatiker Anwendungsentwicklung).
- Projektinhaber: Gerde – Ausbilder (nicht Azubi), inhaltlicher Reviewer und Admin;
  baut die Plattform primär für seine Azubis.
- Stack: **Symfony 7.4 LTS (PHP 8.3+), Twig, MariaDB, Symfony UX (Turbo/Stimulus),
  Tailwind CSS**.
- Sprachen: Code/Commits Englisch; UI i18n-fähig (Standard Englisch, Deutsch über
  Umschalter `/locale/{en|de}`, Browser-Erkennung); UI-Texte in
  `translations/*.{en,de}.yaml`; Projekt-Doku Deutsch.

## Lies zuerst

- `docs/01-projektplan.md` – Vision, Phasen, MVP-Scope
- `docs/02-regeln.md` – verbindliche Projektregeln (Details)
- `docs/03-architektur.md` – Stack, Struktur, Sicherheitsarchitektur
- `docs/04-datenmodell.md` – Entities, Content-Workflow, Voting/Moderation, Klassen/Uploads
- `docs/05-inhalte.md` – inhaltliches Konzept (Pilot, offene Fragen)
- `docs/06-phase1-umsetzung.md` – Umsetzungskonzept/Status
- `docs/07-daily-facts.md` – Daily-Fact-Konzept/Status
- `docs/08-rebuild-plan.md` – Rebuild-Plan
- `docs/09-backup.md` – Backup-/Restore-Konzept (Phase 1f)
- `docs/decisions.md` – Entscheidungsprotokoll (append-only)

## Projektspezifische Regeln

1. **Inhalts-Review (global Regel 10):** Gilt hier für alle selbst erstellten oder
   recherchierten Lerninhalte, Übungsaufgaben, Fakten und Antworten. Bereits
   geprüfte, unveränderte Inhalte nicht erneut prüfen.
2. **KI-Inhalte nie ungeprüft live:** `source: ai` + Status `submitted`,
   menschliches Review vor `published`. Jede Aufgabe braucht Musterlösung und
   Erklärung.
3. **Urheberrecht:** Keine Original-IHK-Prüfungsfragen oder fremde
   urheberrechtlich geschützte Inhalte kopieren; eigene Fragen im IHK-Stil.
4. **Markdown-UGC:** ohne Raw-HTML rendern (league/commonmark mit
   `html_input: escape`, keine unsicheren Links); Twig-Autoescaping bleibt an.
5. **Uploads niemals öffentlich:** privater Eingang, Zugriff nur Uploader +
   Berechtigte (Voter), Storage außerhalb Webroot, EXIF entfernen,
   Rechte-Bestätigung Pflicht. KI-Verarbeitung von Uploads erst nach
   Datenschutz-Entscheidung (ADR).
6. **Verwaltete Schüler-Accounts:** nur Name/Benutzername (keine E-Mail,
   Minderjährige/Datensparsamkeit), Einmal-Passwort nur einmal anzeigen,
   Passwortwechsel beim ersten Login serverseitig erzwingen.
7. **Rechtliches vor Öffentlichkeit:** Impressum, Datenschutz, Nutzungsbedingungen
   und EU-Hosting/AVV vor dem ersten öffentlichen Deploy; kein Tracking/Analytics
   von Drittanbietern.
8. **Auth/Sicherheit (projektspezifisch):** E-Mail-Verifizierung ist Voraussetzung
   für Schreibrechte (Erstellen, Bewerten, Melden); Login-Throttling und
   Rate-Limits für sensible Endpunkte; aktuell Rollen `ROLE_USER`, `ROLE_CREATOR`,
   `ROLE_GROUP_MANAGER`, `ROLE_MODERATOR`, `ROLE_ADMIN` (siehe
   `docs/03-architektur.md`); Details in `docs/02-regeln.md` und
   `docs/03-architektur.md`.
9. **Scope:** MVP = Phase 1 laut Projektplan; UGC-Editor, Voting,
   Prüfungssimulation erst Phase 2/3; nichts ungefragt vorbauen.
10. **Entscheidungen dokumentieren:** Architektur-Entscheidungen in `docs/`
    (ADR-kurz: Kontext → Entscheidung → Konsequenzen).

## Aktueller Status

**Rebuild (2026-12-10 bis 2027-01-01):** Anwendungscode neu aufgebaut in
Blöcken 1–23 gemergt (alter Stand im Branch `archive/phase-1`); Block 23
(Karteikarten-Aufgaben) abgeschlossen (freigegeben, PR #11). Stand:

- **Auth:** Registrierung (`/register`), E-Mail-Verifizierung (signierter Link,
  erneut senden per `/email/resend`), Login/Logout (CSRF, Throttling),
  Passwort-Reset (`/forgot-password`, `/reset-password/{token}`), Rollen
  `ROLE_USER`/`ROLE_CREATOR`/`ROLE_MODERATOR`/`ROLE_ADMIN`.
- **i18n:** Standard Englisch, Deutsch über Umschalter (`/locale/{en|de}`),
  Browser-Erkennung (`Accept-Language`); UI-Texte in `translations/*.{en,de}.yaml`.
- **Inhalte:** Profession/Topic/Lesson, Markdown (Raw-HTML escaped) unter
  `/learn`, YAML-Import `app:content:import`, Review-Veröffentlichung
  `app:content:publish`. Pilot LF5 (`content/fachinformatiker-ae/schule/lf-05.yaml`).
- **Daily Fact:** `/facts` + Karte auf Startseite, `app:facts:import`,
  `app:facts:publish` (`content/facts.yaml`, geprüft).
- **Dark Mode:** Umschalter hell/dunkel in der Navigation (`localStorage` +
  System-Fallback, Pre-Paint-Script im `<head>`, Tailwind `@custom-variant dark`).
- **Demo (nur dev/test):** `app:demo:seed` legt drei Demo-Konten an
  (admin@learningside.local / Admin!Test2026; azubi@learningside.local /
  Azubi!Test2026; lehrer@learningside.local / Lehrer!Test2026 mit
  `ROLE_GROUP_MANAGER` und Demo-Gruppe „Demo-Gruppe FIAE“) sowie für jedes Übungs-Szenario ein Beispiel unter LF5
  (`demo-draft`, `demo-draft-no-lesson`, `demo-submitted`, `demo-rejected`,
  `demo-published`, `demo-pending-change`, `demo-rejected-change`,
  `demo-versions`, `demo-revert-pending`, `demo-promoted`/`demo-promoted-copy`,
  `demo-slug-change`; `DemoExerciseSeeder`, setzt nur diese `demo-*`-Übungen
  zurück); Quick-Login-Buttons auf der Login-Seite (`POST /dev/quick-login`).
  Beide Funktionen sind außerhalb von `dev`/`test` gesperrt.
- **Admin-/Workflow-UI:** `/admin` (nur `ROLE_MODERATOR`/`ROLE_ADMIN`, serverseitig
  per `access_control` + `#[IsGranted]`): Berufe, Themen, Lektionen und Daily
  Facts anlegen/bearbeiten; Workflow `draft → submitted → published/rejected`
  (Ablehnungsgrund in `reviewNote`; Inhaltsänderungen an veröffentlichten
  Inhalten setzen zurück auf `submitted`).
- **Übungs-Admin-Editor (Block 15):** `/admin/exercises` (Liste mit Statusfilter,
  eigener **Bearbeiten**- und **History**-Button je Zeile, Anzeige Lektion +
  Thema, abgekürzte Quelle `M`/`KI` mit vollem Text als Tooltip/Screenreader-
  Label, Karten-/Zeilenabstand), eigene History-Seite
  `/admin/exercises/{id}/history` (übersichtliche Versionskarten mit Frage,
  Review getrennt nach Person/Grund, Revert ohne Bearbeitungsformular, `-` wenn
  keine Aktion möglich), Herkunft/Ursprung bei Promote auf beiden History-Seiten
  als Vermerk verlinkt (`Exercise.sourceExercise`; Quell-Übung zeigt erstellte
  neue Übung), Markdown-Hilfetext unter Textfeldern, farblich unterteilte
  Formularbereiche durchs ganze Projekt (Meta/Settings blau, Inhalt violett,
  Optionen amber, Auth blau) und farbige Status-Badges (Entwurf grau,
  Eingereicht blau, In Prüfung indigo, Veröffentlicht grün, Abgelehnt rot,
  Gemeldet amber, Archiviert violett), Bestätigungsdialog vor dem
  Veröffentlichen, `/admin/exercises/new` (Weiterleitung zurück zur Liste nach
  Anlegen; Slug-/Lektionsfehler inline am Formular) und
  `/admin/exercises/{id}/edit` für MC-Übungen mit Antwortoptionen
  (Stimulus-Controller zum Hinzufügen/Entfernen; Lektionstitel ohne doppeltes
  Thema bei gesperrtem Thema); Slug erlaubt `ä/ö/ü/ß` (Kleinbuchstaben);
  Workflow einreichen/veröffentlichen/ablehnen (Begründung Pflicht),
  veröffentlichte Änderungen als ausstehende `ExerciseRevision` (Live-Version
  bleibt, bis freigegeben/abgelehnt; frühere veröffentlichte Versionen per
  Revert wieder vorlegbar oder per Promote als neue Übung anlegbar), Thema
  veröffentlichter Übungen gesperrt, Lektion veröffentlichter Übungen kann
  geändert werden und wird sofort übernommen (ohne Revision), alle Aktionen
  mit CSRF-Schutz; noch ohne Dashboard-Zähler für Übungen.
- **Rechtliches & Live-Bereitschaft (Block 16):** Rechtsseiten `/imprint`,
  `/privacy`, `/terms` (DE/EN, Footer-Links; Betreiber-/Kontakt-/Hoster-/Mail-
  angaben als Platzhalter über `LEGAL_OPERATOR_NAME`, `LEGAL_OPERATOR_ADDRESS`,
  `LEGAL_CONTACT_EMAIL`, `LEGAL_OPERATOR_PHONE`, `LEGAL_OPERATOR_DETAILS`,
  `LEGAL_HOSTING_PROVIDER`, `LEGAL_MAIL_PROVIDER` – echte Angaben + EU-Hoster/
  AVV vor öffentlichem Livegang eintragen); Pflicht-Checkbox für
  Nutzungsbedingungen/Datenschutz bei der Registrierung; Security-Header mit
  CSP-Nonce pro Request (`SecurityHeadersSubscriber`, Nonce auch für
  `style-src`/Turbo, HSTS in Prod, X-Content-Type-Options, Referrer-Policy,
  X-Frame-Options, Permissions-Policy; kein Drittanbieter-Importmap-Polyfill);
  eigene 404/429/500-Seiten ohne technische Details; Prod-Smoke-Test
  (`APP_ENV=prod APP_DEBUG=0`) grün; Backup-/Restore-Konzept + Skripte
  (`docs/09-backup.md`, `scripts/backup-db.sh`, `scripts/restore-db.sh`;
  verschlüsselte Pipes ohne Klartext-Temp, automatisches Sicherheitsbackup
  und Migrationen beim Restore; Cron/Passphrase/EU-Speicher und erster
  Restore-Test vor Livegang).
- **Gruppen & verwaltete Accounts (Block 17, Phase 2a):** `LearningGroup`
  (`kind`: Schule/Betrieb, `manager`, optionales Schuljahr, archivierbar) und
  `User`-Erweiterungen (`username` unique nullable, `managedBy`,
  `learningGroup`, `mustChangePassword`, `initialPasswordShownAt`, `active`,
  E-Mail nullable für verwaltete Konten). Login per **E-Mail oder
  Benutzername** (`UserRepository::loadUserByIdentifier`), Rolle
  `ROLE_GROUP_MANAGER` (erbt `ROLE_CREATOR`), `LearningGroupVoter`/
  `ManagedAccountVoter`, `app:user:promote`. UI unter `/groups`: eigene Gruppen
  anlegen/bearbeiten/archivieren, verwaltete Konten (auch ohne Gruppe) anlegen
  (Benutzername aus Anzeigename + Kollisions-Suffix, zufälliges Einmal-Passwort
  nur einmal angezeigt, nur Hash gespeichert), Einmal-Passwort zurücksetzen,
  Konto deaktivieren/reaktivieren; `/account/password` mit Zwang zum
  Passwortwechsel beim ersten Login (`AccountEnforcementSubscriber`),
  deaktivierte Konten werden bei Login und in bestehenden Sitzungen gesperrt.
  Konten können bearbeitet werden (Anzeigename, Gruppe wechseln/zuweisen/entfernen);
  Zugangsdaten lassen sich einmalig an eine eingegebene E-Mail-Adresse senden
  (Adresse wird nicht gespeichert); beim Zwang-Passwortwechsel ist kein altes
  Passwort nötig.
- **Einladungen per Arbeits-E-Mail (Block 18, Modus B):** `Invite`-Entity +
  `InviteStatus` (`pending`/`accepted`/`expired`/`revoked`), Migration;
  `InviteService` erzeugt 7-Tage-Token (Raw-Token nur in E-Mail, DB speichert
  SHA-256-Hash), versendet Einladungs-Mail und legt bei Annahme einen
  verifizierten `User` (optional in der Gruppe) an; `InviteVoter` schützt
  Widerruf durch den Einladenden/Admin. UI: `/groups/invites/new` (E-Mail,
  optional Anzeigename/Gruppe), offene Einladungen mit Widerruf unter `/groups`
  und Gruppendetail, öffentliche Annahme `/invite/{token}` mit Pflicht-Checkbox
  Nutzungsbedingungen/Datenschutz; Rate-Limit `invites` (20/Std. pro Manager);
  abgelaufene/widerrufene/bereits angenommene Links liefern 410, unbekannte
  404, E-Mail-Konflikt 409. Angenommene Einladungen erscheinen als
  Gruppenmitglieder. `app:invites:expire` (täglich per Cron) läuft abgelaufene
  offene Einladungen ab und anonymisiert sie (E-Mail/Anzeigename/Gruppe leer,
  Token-Hash/Status/Zeitstempel bleiben); Fortschrittsübersicht und Uploads
  folgen.
- **Gruppen-Fortschrittsübersicht (Block 19):** `GroupProgressService`
  aggregiert je Gruppenmitglied Versuche, bearbeitete/bestandene/offene
  Übungen (Pool = veröffentlichte Übungen in veröffentlichten Lektionen
  aktiver Berufe) und die letzte Aktivität (spätester Versuch oder letzter
  Login); Anzeige auf `/groups/{id}` (nur Manager/Admin per Voter) mit
  Hinweis „nur Lernfortschritt, keine weiteren Profildaten“. Eingeladene
  Konten erscheinen wie verwaltete Mitglieder; Datenschutzerklärung
  `data_learning` um Sichtbarkeit für Gruppen-Manager/Admins ergänzt.
- **Upload-Eingang (Block 20):** `Upload`-Entity + `UploadStatus`
  (`new`/`in_review`/`converted`/`rejected`/`archived`) + Migration;
  `UploadStorage` speichert privat unter `var/uploads/<env>/` mit UUID-Namen
  (außerhalb Webroot, `app.upload_dir`); `UploadService` prüft Rechtebestätigung,
  MIME + Endung (nur JPG/PNG/WebP/PDF), Größe (10 MB), Kontingent (20 aktive
  Uploads) und entfernt Metadaten per `UploadSanitizer` (JPEG EXIF/Kommentare,
  PNG tEXt/eXIf/iTXt/zTXt/tIME, WebP EXIF/XMP; PDF unverändert); `UploadVoter`
  erlaubt Zugriff nur Uploader + Moderatoren/Gruppen-Manager/Admins;
  `/uploads`/`/uploads/new` mit Pflicht-Checkbox und Hinweis „Namen schwärzen“,
  Rate-Limit `uploads` (20/Std. pro Nutzer), Download nur als Attachment über
  `/uploads/{id}/file`; Datenschutzerklärung `data_uploads` ergänzt. Das
  Upload-Verzeichnis `var/uploads/<env>/` muss für den PHP-FPM-Benutzer
  (`www-data`, UID 82) beschreibbar sein; Tests schreiben getrennt nach
  `var/uploads_test/<env>/`. Noch ohne
  Moderations-Queue/Sortierung und Aufgaben-Erstellung aus Uploads.
- **Upload-Übersicht, Review & Aufgaben aus Uploads (Block 21):**
  `/admin/uploads` (Moderatoren, Gruppen-Manager, Admins; serverseitig per
  `access_control` + `#[IsGranted]`) mit Statusfilter und Detailseite
  `/admin/uploads/{id}`: Download (weiter nur als Attachment), Inline-Vorschau
  `/uploads/{id}/preview` für JPG/PNG/WebP/PDF (nur Uploader/Berechtigte;
  „Vorschau“-Button öffnet Bilder in einem Modal (native `<dialog>` via
  Stimulus, Bild wird erst beim Öffnen geladen), zusätzlich „In neuem Tab
  öffnen“ für Bilder (gestaltete Ansicht `/uploads/{id}/view` mit Rahmen,
  Titel, Download/Original) und PDFs (`/uploads/{id}/preview` im Browser-Viewer);
  „Ansehen“-Links auch in Upload- und Admin-Liste), manuelle
  Kategorisierung nach Beruf/Thema,
  Zuweisung an aktive Mitarbeitende (`User::isStaff()`,
  `UserRepository::findActiveStaff()`), Workflow `new → in_review → rejected`
  (Begründung Pflicht; Uploader sieht Status und Grund unter `/uploads`) oder
  `archived`; „Prüfung starten“ (und das automatische Starten beim Anlegen
  einer Aufgabe aus `new`) weist den Upload der startenden Person zu, sofern
  noch keine Zuweisung besteht; bestehende Zuweisungen bleiben erhalten; alle
  Aktionen mit CSRF-Schutz. „Aufgabe aus Upload erstellen“
  öffnet den bestehenden Editor unter `/admin/exercises/new?upload={id}` (Thema
  vorbefüllt, Bezug `Exercise.createdFromUpload`; Gruppen-Manager haben keinen
  Zugriff auf den Aufgaben-Editor und sehen auch keine verknüpften
  Aufgaben-Daten auf der Upload-Detailseite); beim Veröffentlichen der Aufgabe
  (UI und CLI `app:exercises:publish`) wird der Upload auf `converted` gesetzt
  (nur aus `new`/`in_review`/`converted`; ist der Upload abgelehnt/archiviert,
  wird die Veröffentlichung mit Fehlermeldung abgebrochen). Inaktive bereits
  zugewiesene Personen bleiben in der Zuordnungsauswahl erhalten (neue
  Zuweisungen nur an aktive Mitarbeitende). Die Herkunft des Uploads ist in
  Übungsliste, Bearbeiten und History verlinkt; Migration ergänzt
  `Upload.profession/topic` und `Exercise.createdFromUpload`. Noch ohne
  Dashboard-Zähler für Uploads.
- **Übungsmodell (Block 11):** `Exercise`, `ExerciseOption`, `Attempt` + Enums
  (`ExerciseType` nur MC, `Difficulty`), Repositories, `ExerciseVoter`,
  `McScoringService` (Single 100/0, Multiple Teilpunkte geklemmt 0–100,
  `passed` = 100) und Migration; noch ohne UI.
- **Übungsimport, Versionierung & Review (Block 12):** `app:content:import`
  unterstützt optionale `exercises` je Lektion (`slug` eindeutig je Thema,
  `type`, `difficulty`, `question`, `explanation`, `options`); idempotent inkl.
  Options-Sync; neue Aufgaben `submitted`/`ai`. Änderungen an publizierten
  Übungen lassen die Live-Version stehen und werden als `ExerciseRevision`
  (`submitted`) vorgemerkt; `app:exercises:publish` tauscht sie nach Review aus
  (optional `--slug=<neu>`), `reject` behält die alte Version, `history` zeigt
  Versionen, `revert` legt eine alte veröffentlichte Version erneut vor,
  `promote` erzeugt daraus eine neue Aufgabe; noch ohne UI/Admin-Editor.
- **Quiz-UI (Block 13):** `/learn/{profession}/{topic}/{lesson}/exercises/{exercise}`
  (nur eingeloggt, nur veröffentlichte Aufgaben): Single-/Multiple-Choice-Formular
  (Symfony Form + CSRF), serverseitige Auswertung über `McScoringService`,
  `Attempt` wird gespeichert, Ergebnis mit Score/Erklärung und „Nochmal versuchen“;
  die Lernseite listet veröffentlichte Übungen. Noch ohne Fortschrittsseite/Admin-Editor.
- **Fortschritt & Übungspool (Block 14):** `/progress` (nur eingeloggt) aggregiert
  eigene `Attempt`s je Thema (gesamt/bearbeitet/bestanden/offen) und zeigt
  Aufgabenstatus/Bestscore; Lernseite und `/progress` blenden bestandene Übungen
  im Pool standardmäßig aus (`?show_passed=1` zeigt sie wieder) und zeigen
  Status an; nur eigene Daten, nur veröffentlichte Übungen in veröffentlichten
  Lektionen aktiver Berufe.
- **Freitext-Aufgaben (Block 22):** `ExerciseType::Freetext`; `Exercise.sampleSolutionMarkdown` und `ExerciseRevision.sampleSolutionMarkdown` (Migration `Version20270101100000`). Admin-Editor: Musterlösungsfeld (Pflicht bei Freitext), Antwortoptionen nur für MC validiert/gespeichert; YAML-Import unterstützt `type: freetext` mit Pflichtfeld `sampleSolution` (inkl. Revision/Pending-Change); Quiz-UI: Textarea-Antwort, Musterlösung + Erklärung erst nach Abgabe sichtbar, danach Selbstbewertung „richtig/falsch“ über `POST /learn/.../exercises/{slug}/attempts/{id}/assess` (CSRF, nur eigener Versuch, 100/0 Punkte) und Fortschritt wie bei MC; Historie zeigt Musterlösung; **keine KI-Bewertung** (bewusst zurückgestellt: vorerst Selbstbewertung, ggf. Anpassung vor Livegang); noch ohne Karteikarten.
- **Karteikarten-Aufgaben (Block 23):** `ExerciseType::Flashcard`; Vorderseite = `questionMarkdown`, Rückseite = `explanationMarkdown` (keine eigenen Spalten/Migration); Admin-Editor (Bereiche passen sich per Stimulus dem gewählten Typ an: Optionen nur bei MC, Musterlösung nur bei Freitext, Flashcard-Hinweis nur bei Karteikarten) und YAML-Import (`type: flashcard`, ohne Optionen/Musterlösung); Quiz-UI: Vorderseite, „Rückseite anzeigen“ (`?reveal=1`), danach Selbstbewertung „Gewusst/Nicht gewusst“ über `POST /learn/.../exercises/{slug}/flashcard/assess` (CSRF, 100/0), Fortschritt wie bei MC/Freitext, alte Versuche nach Typwechsel werden ignoriert; noch ohne Spaced Repetition.
- **Tests/CI:** `composer check` grün (436 Tests, 6027 Assertions); GitHub-Repo
  öffentlich (`Errenge/learningside`), CI aktiv, Arbeitsweise mit Branch + PR.

## Vor öffentlichem Livegang – WICHTIG

- **Rechtstexte vor Livegang nochmals genau prüfen:** Gerde hat bei der
  Block-16-Freigabe ausdrücklich vermerkt, dass **Impressum,
  Datenschutzerklärung und Nutzungsbedingungen** vor dem öffentlichen Livegang
  noch einmal genau durchgesehen werden müssen (Inhalt, Formulierungen,
  Rechtsgrundlagen, Platzhalter). Die aktuellen Texte sind geprüfte Entwürfe,
  aber keine abschließende Rechtsberatung.
- Vor Livegang außerdem zwingend: alle `LEGAL_*`-Variablen mit echten Daten
  füllen (inkl. `LEGAL_OPERATOR_PHONE`, `LEGAL_OPERATOR_DETAILS`,
  `LEGAL_HOSTING_PROVIDER`, `LEGAL_MAIL_PROVIDER`), EU-Hoster + AVV und
  Mailversand ohne Drittlandbezug klären, TLS/HTTPS mit HSTS aktivieren
  (Korrektes HTTPS-Handling für `cookie_secure: auto` sicherstellen),
  Backup-Cron/Passphrase/EU-Speicher einrichten und Restore-Test durchführen,
  Log-Löschung nach 14 Tagen konfigurieren/nachweisen sowie die
  Checkbox-Akzeptanz (Nutzungsbedingungen/Datenschutz) bei Registrierung
  dokumentieren/prüfen.

## Sicherheitshinweis (Git-Historie)

- Ursprünglich lag im Bootstrap-Commit (ursprünglich `e3f384f`, nach dem
  Rewrite `6305bb4`) in `.env.dev` ein alter Dev-`APP_SECRET` (32 Zeichen,
  zufallsartig). Der Folge-Commit (ursprünglich `a29e5c9`, jetzt `0a0598b`) hat
  ihn durch einen leeren Wert mit Hinweis auf `.env.local` ersetzt; in
  aktuellen Projektdateien (`.env`, `.env.dev`, `.env.test`, `.env.local`,
  `.env.docker`, `.env.test.local` und sonstigen Dateien außerhalb von `.git`)
  ist er nicht mehr enthalten (geprüft 2026-12-21).
- Am 2026-12-22 wurde die Git-Historie bereinigt (`git filter-repo`): Der alte
  Wert wurde in allen Commits durch `***REMOVED***` ersetzt (lokal 0 von 582
  Blobs). Das ursprüngliche GitHub-Repo war öffentlich; es wurde gelöscht und
  als neues Repo `Errenge/learningside` neu angelegt (Default-Branch `main`;
  Branches `main` und `archive/phase-1`). Das neue Repo ist seit 2026-12-22
  wieder **öffentlich**. Alte PR-Refs/Commits sind nicht mehr über GitHub
  erreichbar (geprüft 2026-12-22).
- Der Wert darf nicht wiederverwendet werden; da das alte Repo öffentlich war,
  gilt: falls er jemals außerhalb lokaler Entwicklung genutzt wurde, als
  kompromittiert behandeln und rotieren.
- Keine eigenmächtige History-Bereinigung (z. B. `git filter-repo`) – nur nach
  ausdrücklicher Freigabe.
- Keine Secrets in neue Commits; `.env.test` enthält nur einen klar als
  Test-Dummy markierten Wert.

**Befehls-Konvention:** PHP/Composer/Symfony immer im Container –
`docker compose exec -T php …`. `APP_ENV` nie in `docker-compose.yml` setzen
(überschreibt PHPUnit `APP_ENV=test`). Mails synchron (`message_bus: false`),
Sessions in `var/sessions/<env>`. Test-DB: `learningside_test` (Zugang in
`.env.test.local`, gitignored).

Beschlossen: Symfony-Stack, local-first/live-ready, Gruppen-Verwaltung
(Lehrer/Ausbilder, Klasse optional) + Upload→Aufgaben-Queue (Phase 2, zunächst
manuell), Account-Anlage pseudonym ODER per Arbeits-E-Mail (Einladung),
IHK-Themenkatalog + Mastery ≥90% (Phase 3), Voting/Moderation + AP-Simulation
(Phase 3), **App-Strategie: PWA** (Phase 3, API-ready).
Inhaltskonzept: `docs/05-inhalte.md` – Pilot LF5; LF1–12 inkl. 10a–12a gegen
KMK-Rahmenlehrplan verifiziert. Block 23 abgeschlossen (freigegeben/gemergt, PR #11); nächster Block offen (zur Wahl z. B. Spaced Repetition für Karteikarten, Aufgaben-Editor für Ersteller/Lehrer, Dashboard-Zähler); Deploy-Entscheidung (EU-Hoster/AVV) steht weiterhin aus.


## Server-Laufzeitumgebung (seit 2026-12-28)

- Laufzeit (Docker: `php`, `nginx`, `db`, `mailpit`) läuft auf `gerd-server`, nicht mehr auf dem Haupt-PC. Lokaler Ordner `D:\Projekte\LearningSide` (alter Pfad `C:\Users\Gerde\Desktop\Projekte` ist Junction auf `D:\Projekte`) bleibt Arbeits-/Quellkopie der Agents; auf dem Server liegt eine synchronisierte Laufzeitkopie unter `/home/gerd-server/projects/LearningSide` (inkl. `.git`-Arbeitsstand und `.env*`; DB nur auf dem Server).
- Web im Heimnetz: <http://192.168.178.188:8080>; von außen per Tailscale-SSH-Tunnel. SSH-Zugang, Sync und Server-Befehle: globale Doku `C:\Users\Gerde\.config\opencode\SERVER.de.md`.
- Codeänderungen vor dem Ausführen/Testen auf dem Server syncen:
  `powershell -NoProfile -ExecutionPolicy Bypass -File C:\Users\Gerde\Desktop\Server-Setup\sync-project.ps1 -Project LearningSide`
  (überträgt Code ohne `vendor/`, `var/`, `.phpunit.cache/`, `assets/vendor/`; führt `composer install`, Migrationen und `tailwind:build` aus; gelöschte Dateien werden auf dem Server nicht automatisch entfernt).
- Checks/Tests auf dem Server: im Server-Projektordner `docker compose exec -T php composer check`; Test-DB `learningside_test` ist eingerichtet.
- Dev-Assets: Nach `asset-map:compile` bzw. Prod-Smoke-Test `public/assets` auf dem Server entfernen (`docker compose exec -T php rm -rf /app/public/assets`), sonst nutzt der Dev-Modus die veraltete `public/assets/importmap.json` und neue JS-Controller fehlen im Browser. CSS wird ausschließlich per `<link>` in `base.html.twig` geladen (kein CSS-Import in `assets/app.js`, da CSP `data:`-Scripts blockiert).
- Keine Commits/Pushes/Branchwechsel ohne Freigabe des Users (unverändert).
