# 07 – Daily Fact (umgesetzt in Block 8)

> Stand: 2026-12-17. Umsetzung: `DailyFact`-Entity, `DailyFactSelector`,
> `app:facts:import`, `app:facts:publish`, Startseiten-Karte + `/facts`.

## Ziel

Jeden Tag ein kurzer, lehrreicher **Fakt zum Beruf** (Start: FIAE) – auf der
Startseite sichtbar, ohne Zusatzaufwand für Azubis.

## Umfang (umgesetzt)

- **Ein globaler „Fakt des Tages" pro Beruf**: deterministisch aus Datum +
  Beruf-Slug gewählt – gleicher Fakt für alle, jeden Tag ein anderer.
- Länge: max. 300 Zeichen, Quelle als Kurzangabe **Pflicht**, `sourceUrl`
  optional (nur `http(s)`).
- Keine Push-Benachrichtigung (Phase 3, PWA).

## Datenmodell

`DailyFact` (`daily_fact`)
- `id` (UUID)
- `fact_key` (string, unique, `[a-z0-9-]`, 3–80) – stabiler Schlüssel für
  Import/Publish
- `profession` (FK, nullable = gilt für alle Berufe)
- `text` (string, max. 300), `source` (string, max. 255),
  `sourceUrl` (nullable, max. 255)
- `origin` (ContentSource: `ai` | `human`), `status` (ContentStatus)
- `createdBy`, `reviewedBy`, `reviewedAt`, `reviewNote` (nullable, max. 500;
  Begründung bei Ablehnung), `createdAt`
- `active` (bool)

## Auswahl

```
index = hexdec(first 8 hex chars of sha256("YYYY-MM-DD|<professionSlug>")) % Anzahl
```

- Grundmenge: `active = true` **und** `status = published`; Fakten des Berufs
  **plus** globale Fakten (`profession IS NULL`), sortiert nach `fact_key`.
- Datum in Zeitzone `app.timezone` (`Europe/Berlin`, `config/services.yaml`).
- Zeitzone und Beruf-Slug sorgen dafür, dass Fakten pro Tag/Beruf stabil sind
  und Berufe sich nicht gegenseitig verschieben.

## Verwaltung (CLI + Admin-UI)

Seit Block 10 lassen sich Fakten auch unter `/admin/facts` (nur
`ROLE_MODERATOR`/`ROLE_ADMIN`) anlegen, bearbeiten, einreichen, veröffentlichen
und mit Pflicht-Begründung ablehnen. Die CLI bleibt für Import/Publish nutzbar:

```powershell
docker compose exec php php bin/console app:facts:import content/facts.yaml
docker compose exec php php bin/console app:facts:publish <key> --reviewer=<admin-mail>
```

- Import ist schema-validiert und idempotent über `fact_key`; neue Fakten sind
  `submitted` (`origin` aus YAML, Standard `ai`).
- Änderungen an veröffentlichten Fakten (Text, Quelle, URL, `origin`, Beruf –
  Beruf nur per Import; die Admin-UI legt den Beruf bei Anlage fest) setzen
  zurück auf `submitted` und leeren den Review (Regel E28).
- Publish nur durch `ROLE_ADMIN`/`ROLE_MODERATOR` (über `ContentWorkflow`).

## Anzeige

- Startseite: Karte „Fakt des Tages" mit Quelle und Link „Alle Fakten".
- `/facts`: Liste aller aktiven, veröffentlichten Fakten (eigener Beruf +
  globale). **Keine Paginierung** – bei wachsendem Bestand nachrüsten.
- Texte über `translations/*.{en,de}.yaml` (`daily_fact.*`, `facts.*`).

## Bewusste MVP-Einschränkung

Es gibt noch keine Berufsauswahl: Bei mehreren aktiven Berufen gilt der erste
aktive Beruf (alphabetisch, `ProfessionRepository::findDefault()`) als
Standard für Startseite und `/facts`. Fakten anderer Berufe werden dort nicht
angezeigt. Wird mit einem Berufs-Umschalter später geöffnet.

## Offen / später

1. Personalisierte Rotation statt globalem Fakt.
2. Redaktion durch Lehrer/Ausbilder (aktuell Admin/Moderator per CLI und
   Admin-UI; Lehrer/Ausbilder-Redaktion Phase 2).
3. Paginierung von `/facts`.
4. Quiz-Variante („Wusstest du?" mit Antwortoptionen).
