# AGENTS.md – Verbindliche Regeln für KI-Sessions

Du arbeitest an **LearningSide**, einer öffentlichen Lernplattform für Auszubildende
(Start: Fachinformatiker Anwendungsentwicklung). Projektinhaber: Gerde – er ist
**Ausbilder** (nicht Azubi) und baut die Plattform primär für seine Azubis;
er ist inhaltlicher Reviewer und Admin.
Stack: **Symfony 7.4 LTS (PHP 8.3+), Twig, MariaDB, Symfony UX (Turbo/Stimulus),
Tailwind CSS**. Inhalte/Doku/UI auf Deutsch, Code/Commits auf Englisch.

## Zusammenarbeit (verbindlich ab 2026-12-10)

1. **Block-Freigabe:** Code wird **nur blockweise** geschrieben und vorgelegt.
   Ein Block = eine zusammenhängende Einheit (z. B. Entity + Repository,
   Controller + Templates, Migration). Nach dem Block **warten**, bis Gerde
   freigibt – erst dann der nächste Block. Kein Code ohne Freigabe.
2. **Kompakt kommunizieren:** kurze Antworten, Stichpunkte/Tabellen, keine
   Wiederholungen, kein Drumherum. Details nur, wenn gefragt wird.
3. **Aussagen prüfen:** Aussagen von Gerde sind Arbeitshypothesen, nicht
   automatisch korrekt. Bei abweichender Einschätzung im Internet recherchieren
   und mit Quelle begründen – zustimmen oder sachlich widerlegen.
4. **Widersprechen statt nicken:** Fehler, Risiken und bessere Alternativen
   klar benennen, auch wenn sie der ursprünglichen Idee widersprechen.
5. **Code-Sprache:** Alles im Code ist Englisch – Bezeichner, Kommentare,
   Strings (Validierung, Flash, Exceptions), Tests. Deutsche UI-Texte stehen
   ausschließlich in `translations/*.de.yaml` und werden über Keys geladen.
6. **Review-Agent vor jeder Freigabe:** Ist ein Code-Block fertig, startet die
   Haupt-Session einen **frischen Review-Agenten mit leerem Kontext**. Er liest
   `AGENTS.md` + Doku und prüft die offenen Änderungen (`git status`/`git diff`)
   auf Korrektheit, Sicherheit, Tests und Regelverstöße. Befunde werden behoben
   und erneut geprüft. **Erst wenn der Reviewer zufrieden ist**, wird der Block
   Gerde zur Freigabe vorgelegt. **Das gilt für jede Änderung** – auch für
   kleine Fixes/Anpassungen, die Gerde direkt anmerkt.
7. **Nach der Freigabe:** Branch anlegen, committen (englische Message), pushen,
   Pull Request erstellen (`gh pr create`) und mergen – `main` bleibt grün.
8. **Inhalts-Prüfung durch zwei Agenten:** Selbst erstellte oder recherchierte
   Inhalte (Lernstoff, Fakten, Fragen …) werden vor der Vorlage von **zwei
   unabhängigen Agenten mit frischem Kontext** auf fachliche Richtigkeit und
   Quellen geprüft. Erst wenn beide OK melden, gehen sie an Gerde.
   **Bereits geprüfte Inhalte, die unverändert geblieben sind, müssen nicht
   erneut geprüft werden** – nur geänderte/neue Inhalte werden neu vorgelegt.

## Lies zuerst

- `docs/01-projektplan.md` – Vision, Phasen, MVP-Scope
- `docs/02-regeln.md` – **verbindliche Regeln (immer einhalten)**
- `docs/03-architektur.md` – Stack, Struktur, Sicherheitsarchitektur
- `docs/04-datenmodell.md` – Entities, Content-Workflow, Voting/Moderation, Klassen/Uploads
- `docs/05-inhalte.md` – inhaltliches Konzept (was gelehrt wird, Pilot, offene Fragen)

## Nicht verhandelbar (Kurzfassung)

1. **Erst planen, dann coden.** Konzept vor Umsetzung; keine Dateien/Code ohne
   Absprache, wenn der Nutzer ausdrücklich Planungsphase wünscht.
2. **Sicherheit serverseitig:** Symfony Voters, CSRF, Form-Validierung,
   Login-Throttling, Rate-Limits. Twig-Autoescaping nie abschalten.
   Markdown-UGC ohne Raw-HTML rendern. SQL nur über Doctrine mit Parametern.
3. **Keine Secrets ins Repo** (`.env.local` gitignored). Kein Tracking,
   Datensparsamkeit (DSGVO), EU-Hosting vor Go-Live, Impressum/Datenschutz/
   Nutzungsbedingungen vor Öffentlichkeit.
4. **Keine Original-IHK-Prüfungsfragen oder fremde urheberrechtlich geschützte
   Inhalte kopieren.** Eigene Fragen im IHK-Stil schreiben.
5. **KI-Inhalte nie ungeprüft live:** `source: ai` + Status `submitted`,
   menschliches Review vor `published`. Jede Aufgabe braucht Musterlösung
   **und Erklärung**.
6. **Qualität:** `strict_types`, PHPStan max, PHP-CS-Fixer (@Symfony), PHPUnit
   für Scoring/Voting/Workflow/Voter-Logik. CI muss grün sein. Lockfiles committen,
   neue Dependencies nur mit Begründung.
7. **Git-Disziplin:** kleine Commits (`feat:`/`fix:`/`docs:`/`refactor:`/`test:`/
   `chore:`), `main` immer lauffähig, Features auf Branches.
8. **Scope respektieren:** MVP = Phase 1 laut Projektplan. UGC-Editor, Voting,
   Prüfungssimulation erst Phase 2. Nicht ungefragt vorbauen.
9. Barrierefreiheit (WCAG 2.1 AA anstreben) und Mobile-first bei jeder UI.
10. Bei Konflikten zwischen diesen Regeln und einer Anfrage: nachfragen statt
    stillschweigend abweichen.
11. **Local-first, live-ready:** vorerst komplett lokal, aber Produktivstandard
    ab Tag 1 (keine Local-only-Abkürzungen). Demo-Seeds nur dev/test.
12. **Uploads niemals öffentlich:** privater Eingang, Zugriff nur Uploader +
    Berechtigte (Voter), Storage außerhalb Webroot, EXIF entfernen,
    Rechte-Bestätigung Pflicht. KI-Verarbeitung von Uploads erst nach
    Datenschutz-Entscheidung (ADR).
13. **Verwaltete Schüler-Accounts:** nur Name/Benutzername (keine E-Mail,
    Minderjährige/Datensparsamkeit), Einmal-Passwort nur einmal anzeigen,
    Passwortwechsel beim ersten Login serverseitig erzwingen.

## Aktueller Status

**Rebuild (2026-12-10 bis 2026-12-17):** Anwendungscode neu aufgebaut in
Blöcken 1–12 gemergt, Block 13 zur Freigabe (alter Stand im Branch `archive/phase-1`). Stand:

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
- **Demo (nur dev/test):** `app:demo:seed` legt zwei Demo-Konten an
  (admin@learningside.local / Admin!Test2026; azubi@learningside.local /
  Azubi!Test2026); Quick-Login-Buttons auf der Login-Seite (`POST /dev/quick-login`).
  Beide Funktionen sind außerhalb von `dev`/`test` gesperrt.
- **Admin-/Workflow-UI:** `/admin` (nur `ROLE_MODERATOR`/`ROLE_ADMIN`, serverseitig
  per `access_control` + `#[IsGranted]`): Berufe, Themen, Lektionen und Daily
  Facts anlegen/bearbeiten; Workflow `draft → submitted → published/rejected`
  (Ablehnungsgrund in `reviewNote`; Inhaltsänderungen an veröffentlichten
  Inhalten setzen zurück auf `submitted`). Aufgaben-Editor folgt in Block 15.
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
- **Tests/CI:** `composer check` grün (282 Tests, 2561 Assertions); GitHub-Repo
  privat (`Errenge/learningside`), CI aktiv, Arbeitsweise mit Branch + PR.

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
  als **privates** Repo `Errenge/learningside` neu angelegt (Default-Branch
  `main`; Branches `main` 5242c5c und `archive/phase-1` 4705bd1). Alte
  PR-Refs/Commits sind damit nicht mehr über GitHub erreichbar (geprüft
  2026-12-22).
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
KMK-Rahmenlehrplan verifiziert. Nächster Block: 14 – Fortschritt & Übungspool (nach Freigabe von Block 13).
