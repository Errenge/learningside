# 04 – Datenmodell, Content-Workflow & Moderation

## Entities (Kern)

### User
- `id` (UUID), `email` (unique), `passwordHash`, `displayName`
- `roles` (JSON: ROLE_USER, ROLE_CREATOR, ROLE_MODERATOR, ROLE_ADMIN – hierarchisch)
- `emailVerifiedAt`, `createdAt`, `lastLoginAt`
- Löschung → personenbezogene Daten entfernen/anonymisieren (Löschkonzept Phase 2)

### Profession (Beruf)
- `id`, `slug` (z. B. `fachinformatiker-ae`), `name`, `description`, `active`

### Topic (Lernfeld / Themenblock)
- `id`, `profession` (FK), `area` (Enum: `school` | `company`)
- `slug`, `title`, `description`, `sortOrder`
- Schule: Referenz auf Lernfeld-Nummer (LF1–LF12); Betrieb: Ausbildungsrahmenplan-Bezug

### Lesson (Lektion)
- `id`, `topic` (FK), `slug`, `title`, `bodyMarkdown`
- `status` (ContentStatus), `source` (Enum: `ai` | `human`)
- `createdBy` (FK User, nullable bei Seed), `reviewedBy` (FK User, nullable), `reviewedAt`
- `reviewNote` (nullable, max. 500 – Begründung bei Ablehnung)
- `sortOrder`, `createdAt`, `updatedAt`

### Exercise (Aufgabe)
- `id`, `slug` (eindeutig je Thema), `lesson` (FK, nullable – auch prüfungssimulations-only), `topic` (FK)
- `type` (Enum: `mc_single` | `mc_multiple` | `freetext` | `flashcard` | `code` [Phase 3])
- `difficulty` (Enum: `easy` | `medium` | `hard`)
- `questionMarkdown`, `explanationMarkdown` (**Pflicht**: warum ist die Lösung richtig?)
- `status` (ContentStatus), `source` (`ai` | `human`)
- `createdBy`, `reviewedBy`, `reviewedAt`, `reviewNote` (nullable, max. 500 – Begründung bei Ablehnung), `createdAt`, `updatedAt`
- MC: `options` (OneToMany ExerciseOption: `text`, `isCorrect`, `sortOrder`)
- Freitext: `sampleSolutionMarkdown` (Selbstvergleich; Musterlösung und Erklärung
  werden erst nach Abgabe angezeigt, danach Selbstbewertung richtig/falsch =
  100/0, keine automatische Bewertung in Phase 2)
- Flashcard (Karteikarte): nutzt `questionMarkdown` als Vorderseite und
  `explanationMarkdown` als Rückseite (keine eigenen Spalten; Vorderseite wird
  gezeigt, Rückseite erst nach Aufdecken, danach Selbstbewertung gewusst/nicht
  gewusst = 100/0)

### ExerciseRevision (Historie & ausstehende Änderungen)
- `id`, `exercise` (FK), `versionNumber` (eindeutig je Aufgabe), `slug`
- Snapshot: `type`, `difficulty`, `questionMarkdown`, `explanationMarkdown`,
  `sampleSolutionMarkdown` (bei Freitext), `options` (JSON), `source`
- `status` (ContentStatus), `reviewedBy`, `reviewedAt`, `reviewNote`, `createdAt`
- Die Live-`Exercise` bleibt bei Änderungen an veröffentlichten Aufgaben
  unverändert, bis die ausstehende Revision bestätigt wird; Ablehnungen und alte
  veröffentlichte Versionen bleiben in der Historie erhalten (Rückgängig machen
  legt eine alte Version als neue ausstehende Revision vor).

### Attempt (Versuch / Fortschritt)
- `id`, `user` (FK), `exercise` (FK), `answer` (JSON), `score` (0-100)
- Freitext: `answer` JSON `{kind: "freetext", text, selfAssessed, correct}`;
  nach Abgabe zunächst `score` 0, die Selbstbewertung setzt `selfAssessed` und
  `score`/`passed` auf 100/true (richtig) bzw. 0/false (falsch)
- Karteikarten: `answer` JSON `{kind: "flashcard", known}`; direkt bei der
  Selbstbewertung gespeichert (`known` true = 100/bestanden, false = 0/nicht
  bestanden)
- `passed` (bool), `createdAt`
- Fortschritt = Aggregation: bestanden, wenn mindestens ein Versuch `passed`
- **`passed` = Score 100** (beschlossen 2026-11-20). Bestandene Aufgaben
  werden im Übungspool standardmäßig ausgeblendet (wiederholbar auf Wunsch).
- **Stabile Exercise-UUID** hält Fortschritt bei Inhaltsänderungen zuordenbar;
  wesentliche Inhaltsänderung → alte Versuche bleiben, Aufgabe ggf. neu reviewen

### Vote (Stimme) – Phase 2
- `id`, `user` (FK), `exercise` (FK), `value` (+1 | −1), `reason` (Enum, nullable:
  `wrong` | `misleading` | `unclear` | `offensive` | `other`), `comment` (optional)
- **Unique-Constraint (user, exercise)** – eine Stimme pro Nutzer, änderbar
- Aggregat an Exercise: `voteScore`, `voteCount` (denormalisiert, transaktional aktualisiert)

### Report / ReviewCase (Meldung/Prüffall) – Phase 2
- `id`, `targetType` (`exercise` | `lesson`), `targetId`
- `reportedBy` (FK User, nullable bei Auto-Flag), `reason`, `details`
- `status` (Enum: `open` | `in_review` | `resolved_kept` | `resolved_removed`)
- `assignedTo` (FK User/Moderator), `decisionNote`, `createdAt`, `resolvedAt`
- **Audit-Log:** jede Moderator-Aktion wird zusätzlich protokolliert (wer/was/wann)

### ExamSimulation (Prüfungssimulation) – Phase 2
- `id`, `profession` (FK), `kind` (`ap1` | `ap2_part1` | `ap2_part2` | `wiso`)
- `title`, `durationMinutes`, Exercises (ManyToMany, geordnet)
- Ergebnis pro Nutzer: Attempt-Referenzen + Gesamtauswertung

## ContentStatus (Workflow für Lesson & Exercise)

```
draft ──► submitted ──► published
              │              │
              ▼              ▼ (Meldung/Auto-Flag)
          rejected        flagged ──► in_review ──► published (kept)
                                   └──► archived (removed)
```

| Status | Bedeutung | Sichtbar für |
|---|---|---|
| `draft` | In Arbeit (Autor oder KI-Seed unimportiert) | Autor, Admin |
| `submitted` | Eingereicht, wartet auf Review | Autor, Moderator |
| `published` | Live, freigegeben | Alle |
| `rejected` | Abgelehnt mit Begründung | Autor, Moderator |
| `flagged` | Automatisch/manual gemeldet, **vorerst ausgeblendet** | Moderator |
| `in_review` | Moderator prüft | Moderator |
| `archived` | Entfernt, nicht mehr nutzbar (Audit bleibt) | Moderator, Admin |

**Regeln:**
- `rejected` ist im MVP ein Endstatus; Überarbeitung + erneute Einreichung ist
  ein möglicher Ausbau (Block 10 dokumentiert). Ablehnungen speichern die
  Begründung in `reviewNote`.
- KI-Seed-Inhalte (`source: ai`) werden mit Status `submitted` importiert und
  **müssen vor `published` ein dokumentiertes menschliches Review durchlaufen**
  (`reviewedBy`, `reviewedAt`).
- Verifizierte Ersteller (später: Lehrer) können direkt `published` beantragen;
  bis dahin gilt für alle UGC: `submitted` → Review.
- Übergänge sind serverseitig erzwungen (Service + Voter), nie per Client-Parameter.

## Voting- & Moderationsregeln (Phase 2)

**Abgabe:** nur eingeloggte, verifizierte Nutzer; eine Stimme pro Aufgabe
(änderbar); optional Grund + Kommentar. Rate-Limit gegen Spam.

**Auto-Flag** (Aufgabe wird `flagged` und ausgeblendet, ReviewCase wird erzeugt):
- `voteScore <= -3`, **oder**
- `voteCount >= 5` und Anteil negativ `> 40 %`

**Manuelle Meldung:** jede Aufgabe/Lektion hat „Melden“-Button (Grund Pflicht,
Freitext optional) → ReviewCase `open`.

**Moderation:**
- Queue-Ansicht für Moderatoren: offene Fälle, Sortierung nach Schwere/Alter
- Entscheidung: `kept` (zurück zu `published`, Stimmen bleiben) oder
  `removed` (→ `archived`, Begründung Pflicht, Autor wird benachrichtigt)
- Jede Entscheidung im Audit-Log; Mehrfach-Missbrauch → Admin kann Schreibrechte
  entziehen (Rolle downgrade)

**Transparenz:** KI-erstellte Inhalte tragen sichtbaren Hinweis
„KI-entworfen, geprüft von …“; Vote-Statistik ist auf der Aufgabe sichtbar.

## Erweiterungen: Gruppen, Accounts & Uploads (beschlossen, Phase 2)

### User – zusätzliche Felder für verwaltete Accounts

- `username` (unique, nullable – öffentliche Accounts nutzen E-Mail)
- `managedBy` (FK User: Lehrer/Ausbilder, nullable) – Kennzeichnung verwalteter Account
- `learningGroup` (FK LearningGroup, nullable – Gruppe ist **optional**)
- `mustChangePassword` (bool) - erzwingt Passwortwechsel beim ersten Login
- `initialPasswordShownAt` (timestamp) - Einmal-Passwort wurde angezeigt
- `active` (bool) – Konto aktiv/deaktiviert; deaktivierte Konten können sich nicht anmelden und werden in bestehenden Sitzungen gesperrt
- Öffentliche Accounts: E-Mail-Verifizierung wie gehabt; pseudonyme verwaltete
  Accounts haben **keine E-Mail** (Datensparsamkeit, Minderjährige)

### LearningGroup (Klasse ODER Azubi-Gruppe des Ausbilders)

- `id`, `name` (z. B. „FIAE-2026A“ oder „Azubis Müller GmbH“),
  `kind` (Enum: `school` | `company`), `schoolYear` (optional)
- `manager` (FK User mit Rolle Gruppen-Manager = Lehrer **oder Ausbilder**)
- `createdAt`, `archivedAt` (nullable)
- Mitglieder = User mit `learningGroup`-FK (verwaltet oder per E-Mail eingeladen)
- **Gruppen sind optional:** Ein Ausbilder kann Azubis auch ganz ohne Gruppe
  anlegen (Beschlossen 2026-11-17: Account-Anlage ist nicht an Klassen gebunden).

### Account-Anlage durch Lehrer/Ausbilder – zwei Modi (beschlossen)

**Modus A – pseudonym/verwaltet** (Azubi will keine eigenen Daten hinterlegen):
Lehrer/Ausbilder gibt nur Namen ein → System erzeugt Benutzername (Slug +
Kollisions-Suffix) + kryptografisch zufälliges Einmal-Passwort → Anzeige
**nur einmal** (kopier-/druckbare Liste) → nur Hash gespeichert → Azubi loggt
sich ein → **erzwungener Passwortwechsel** → fertig. Reset durch
Lehrer/Ausbilder erzeugt neues Einmal-Passwort (gleicher Flow). Keine E-Mail.

**Modus B – mit Arbeits-E-Mail** (Ausbilder legt Azubi mit Firmen-E-Mail an):
Ausbilder gibt E-Mail (+ optional Name/Gruppe) ein → System erzeugt **Einladung**
(Signierter, einmaliger, ablaufender Link, z. B. 7 Tage Gültigkeit) → Azubi
öffnet Link, bestätigt E-Mail und setzt eigenes Passwort → normaler
verifizierter Account (optional Gruppe zugeordnet). Kein Einmal-Passwort nötig.

### Invite (Einladung, Modus B)

- `id`, `email`, `displayName` (optional), `invitedBy` (FK User), `learningGroup` (FK, nullable)
- `tokenHash` (SHA-256 des 7-Tage-Tokens, Rohtoken nur in der E-Mail), `expiresAt`, `acceptedAt` (nullable), `createdAt`
- `status` (Enum: `pending` | `accepted` | `expired` | `revoked`)
- Rate-Limit auf Einladungen (20/Stunde pro Manager); Widerruf durch Einladenden/Admin möglich.
- Firmen-E-Mail = personenbezogenes Datum → Rechtsgrundlage (Ausbildungs-
  verhältnis) in Datenschutzerklärung dokumentieren.

### Rechte & Rollen

- Gruppen-Manager sieht/verwaltet **nur eigene Gruppen**; Fortschritts-Übersicht
  pro Gruppe/Mitglied (Versuche, bestanden/offen, letzte Aktivität).
- Rollen-Hierarchie: `ROLE_USER` < `ROLE_CREATOR` < `ROLE_GROUP_MANAGER`
  (Lehrer/Ausbilder, erbt Ersteller-Rechte); `ROLE_MODERATOR` und `ROLE_ADMIN`
  separat. Gruppen-Manager ≠ automatisch Moderator öffentlicher Inhalte.
- **Berechtigungen verwalteter Azubi-Accounts (beschlossen):** lernen, Versuche,
  eigener Fortschritt, Inhalte melden, Uploads einreichen – **kein**
  öffentliches UGC/Voting (dafür verifizierte Accounts).

### Upload (Datei-Eingang, Phase 2)

- `id` (UUID), `uploadedBy` (FK User), `originalName`, `storedPath` (UUID-Datei
  in `var/uploads/`, außerhalb Webroot), `mimeType`, `sizeBytes`
- `status` (Enum: `new` | `in_review` | `converted` | `rejected` | `archived`)
- `profession`/`topic` (FK, nullable – Sortierung durch Berechtigte)
- `note` (Uploader-Notiz, z. B. „Klausur LF5, bitte Aufgabe zu SQL daraus“)
- `reviewNote`, `assignedTo` (FK Moderator/Lehrer, nullable)
- `rightsConfirmedAt` (Pflicht-Checkbox des Uploaders: Rechte + keine
  personenbezogenen Daten Dritter)
- `createdAt`, `updatedAt`
- Verknüpfung: `Exercise.createdFromUpload` (FK Upload, nullable) –
  nachvollziehbare Herkunft; Upload bleibt privat archiviert.

### Upload-Workflow

```
new ──► in_review ──► converted (Aufgabe veröffentlicht, normaler Content-Workflow)
             │
             ├──► rejected (Begründung Pflicht, Uploader sieht Status)
             └──► archived
```

- **Zugang (beschlossen):** Uploads nur für eingeloggte Nutzer (jede Rolle,
  auch verwaltete Schüler); Rate-Limit + Kontingent pro Nutzer.
- Sichtbar nur für Uploader + Berechtigte (Moderator/Lehrer/Admin), Voter erzwingt.
- Sortierung/Kategorisierung **zunächst manuell** durch Berechtigte (beschlossen);
  KI-gestütztes Tagging später.
- Aufgaben-Erstellung aus Upload: **zunächst manuell** (Editor für Berechtigte);
  KI-Vorschläge später (siehe `03-architektur.md`) → immer
  `submitted` + menschliches Review vor `published`.

## Prüfungskatalog & Mastery (beschlossen 2026-11-17, Umsetzung Phase 3)

Anforderung: Azubi sieht eine **Liste aller prüfungsrelevanten IHK-Themen**
(z. B. zur Zwischenprüfung/AP1), übt pro Thema und bekommt das Thema bei
**≥ 90 % richtigen Antworten als „abgeschlossen“** angezeigt.

### Exam (Prüfung)
- `id`, `profession` (FK), `kind` (Enum: `ap1` | `ap2_software` | `ap2_algorithms` | `wiso`)
- `title`, `description`, `officialRef` (z. B. „§ 8 FIAusbV“), `active`

### ExamTopic (Katalog-Thema)
- `id`, `exam` (FK), `title`, `description`, `officialRef` (Quelle im
  Ausbildungsrahmenplan/Prüfungskatalog), `sortOrder`
- Verknüpfung zu `Topic`/Lernfeldern (ManyToMany) und **Aufgabenpool**
  (ManyToMany zu Exercise, nur `published`)
- Katalog = Themen-Struktur aus offiziellen Ordnungsmitteln/Prüfungskatalogen,
  **keine Originalfragen** (Regel D24)

### TopicMastery (Fortschritt pro Azubi × Katalog-Thema)
- `user` (FK), `examTopic` (FK), Unique-Constraint (user, examTopic)
- `attemptedCount`, `bestScoreAvg` (0–100), `status` (Enum: `open` | `in_progress` | `mastered`)
- `masteredAt` (nullable), `updatedAt`
- Wird aus Attempts berechnet (Service, gecached; Neuberechnung bei neuem Versuch)

### Mastery-Regel (Vorschlag zur Bestätigung, Default 90 %)
- Pro Aufgabe zählt der **beste Versuch** (Score 0–100).
- Thema `mastered`, wenn **alle** Aufgaben des Pools ≥ 1× bearbeitet **und**
  Schnitt der besten Versuche **≥ 90 %** (Schwellenwert konfigurierbar).
- Pool ändert sich (neue Aufgabe) → Mastery wird neu bewertet (kann zurück auf
  `in_progress` fallen); für den Azubi transparent angezeigt.
- UI: Themenliste je Prüfung mit Status (offen/in Arbeit/✓ abgeschlossen),
  Prozentanzeige, Button „Üben“ → gefilterte Aufgabenansicht.
- PHPUnit-Pflicht für die Mastery-Berechnung (Regel B7).

## Seed-Inhalte (`content/`)

- YAML-Dateien je Lernfeld/Themenblock, Schema-validiert beim Import
  (`app:content:import`), Import idempotent über stabile Slugs/UUIDs
- Felder entsprechen den Entities; `source: ai`, `status: submitted`
- Beispielstruktur:

```yaml
profession: fachinformatiker-ae
area: school
topic: { slug: lf-05, title: "LF5 – Software zur Verwaltung von Daten anpassen", lfNumber: 5 }
lessons:
  - slug: einfuehrung-oop
    title: "Einführung in objektorientierte Programmierung"
    body: |
      # … Markdown …
    exercises:
      - slug: oop-basics
        type: mc_single
        difficulty: easy
        question: "Was beschreibt eine Klasse in der OOP?"
        options:
          - { text: "Einen Bauplan für Objekte", correct: true }
          - { text: "Eine konkrete Instanz", correct: false }
        explanation: "Eine Klasse ist der Bauplan; das Objekt die Instanz davon."
```
