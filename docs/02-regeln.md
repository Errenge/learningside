# 02 – Verbindliche Regeln

Diese Regeln gelten **immer** – für menschliche und KI-Beiträge gleichermaßen.
Änderungen an diesen Regeln nur nach ausdrücklicher Absprache mit dem Projektinhaber.

## A. Arbeitsweise

1. **Erst planen, dann coden.** Jedes Feature bekommt vor der Umsetzung ein kurzes
   Konzept (Ziel, Ansatz, betroffene Entities/Seiten, Risiken). Keine Code-Änderungen
   ohne abgesegnetes Konzept.
2. **Git ab Tag 1.** Kleine, thematisch geschlossene Commits mit aussagekräftigen
   Messages (Konzept: `feat:`, `fix:`, `docs:`, `refactor:`, `test:`, `chore:`).
   `main` ist jederzeit lauffähig; Features auf Branches.
3. **Entscheidungen dokumentieren.** Architektur-Entscheidungen werden in
   `docs/` festgehalten (kurzes ADR-Format: Kontext → Entscheidung → Konsequenzen).
4. **Sprachen:** Inhalte, Doku und UI-Texte auf **Deutsch**; Code, Bezeichner,
   Commits und Kommentare auf **Englisch**. **Auch Strings im Code sind
   englisch** (Validierungs-/Flash-Meldungen, Exceptions) und **Routen/URLs**
   (`/register`, `/forgot-password`, `/reset-password/{token}`). Angezeigte
   Texte liegen in `translations/*.{en,de}.yaml` (Domains `messages`,
   `validators`) und werden über Keys geladen. Standardsprache ist **Englisch**.

## B. Code-Qualität

5. PHP: aktuelle LTS-Version, `declare(strict_types=1);` in jeder Datei.
6. **PHPStan Level max** und **PHP-CS-Fixer** (Symfony-Standard) müssen grün sein.
7. **Tests sind Pflicht** für: Punkte-/Auswertungslogik, Voting-Regeln,
   Workflow-Übergänge, Rechte-Checks (Voters). PHPUnit, keine Tests löschen um
   Builds zu reparieren.
8. **Minimal-Dependencies:** Jede neue Composer-/npm-Abhängigkeit braucht eine
   Begründung. Lockfiles (`composer.lock`, `package-lock.json`) werden committet.
   `composer audit` läuft in CI.
9. Datenbank-Zugriff ausschließlich über Doctrine ORM/Query Builder mit
   Parametern – **niemals** String-konkateniertes SQL. Schema-Änderungen nur über
   Migrationen.

## C. Sicherheit

10. **Rechte-Checks immer serverseitig** (Symfony Security + Voters). UI-Ausblenden
    ist kein Schutz.
11. **CSRF-Schutz** auf jedem Formular; Symfony-Formulare nutzen, keine
    handgebauten POST-Endpunkte ohne Token.
12. **Login-Throttling** und **Rate-Limits** auf Registrierung, Voting,
    Inhalt-Erstellung und Meldungen (Spam-/Missbrauchsschutz).
13. Passwörter ausschließlich über den Symfony PasswordHasher (auto). Niemals
    eigene Krypto, niemals Klartext- oder reversible Speicherung.
14. **UGC-Rendering:** Markdown wird ohne Raw-HTML gerendert (HTML immer escapen
    oder strikt sanitizen). Twig-Autoescaping niemals abschalten.
15. **Secrets niemals ins Repo.** `.env.local` ist gitignored; Produktiv-Secrets
    nur als Server-Umgebungsvariablen. Keine Keys in Logs, Screenshots, Doku.
16. **HTTPS überall** (Prod erzwingen), Security-Header (CSP, X-Content-Type-Options,
    Referrer-Policy, Frame-Options).
17. E-Mail-Verifizierung ist Voraussetzung für Schreibrechte (Erstellen, Bewerten,
    Melden).
18. Sessions/Cookies: `HttpOnly`, `Secure`, `SameSite=Lax` (Standard von Symfony
    nicht abschwächen).
19. Fehlerausgabe: Prod zeigt niemals Stacktraces/Details (`APP_ENV=prod`,
    Error-Pages). Logs enthalten keine personenbezogenen Daten außer nötiger IDs.

## D. Datenschutz & Recht (öffentliche Plattform, DE/EU)

20. **DSGVO-Grundsatz Datensparsamkeit:** Nur erheben, was nötig ist. Kein
    Tracking, keine Analytics-Drittanbieter, keine unnötigen Cookies → kein
    Cookie-Banner nötig, solange sich das nicht ändert.
21. **EU-Hosting** und Auftragsverarbeitungsvertrag mit dem Hoster – vor dem
    ersten öffentlichen Deploy.
22. **Impressum, Datenschutzerklärung, Nutzungsbedingungen** sind live, bevor
    die Seite öffentlich erreichbar ist.
23. **Löschkonzept:** Nutzer können ihr Konto löschen; dabei werden personenbezogene
    Daten entfernt/anonymisiert (Versuche, Stimmen). Inhaltliche Beiträge werden
    anonymisiert oder entfernt – Konzept in Phase 2 finalisieren.
24. **Urheberrecht:** Keine Original-IHK-Prüfungsfragen, keine Buchtexte, keine
    fremden Bilder/Grafiken ohne Lizenz. Eigene Fragen im IHK-Stil sind erlaubt.
    Quellenangaben, wo sinnvoll.
25. **UGC-Lizenz:** Mit dem Einstellen bestätigen Nutzer, dass ihre Beiträge
    unter einer freien Lizenz (Vorschlag: CC BY-SA 4.0) stehen und sie die Rechte
    daran haben. KI-entworfene Inhalte werden als solche markiert.
26. **Melde- und Abhilfeverfahren** (DSA): Jeder Inhalt hat eine Melde-Funktion;
    Meldungen werden zeitnah geprüft und Entscheidungen protokolliert.

## E. Inhalt & Qualität

27. **Jede Aufgabe braucht:** klare Frage, korrekte Antwort/Musterlösung und eine
    **Erklärung** („warum ist das richtig?“). Kein Quiz ohne Lerneffekt.
28. **KI-entworfene Inhalte gehen nie ungeprüft live.** Sie werden als
    `source: ai` markiert und durchlaufen vor Veröffentlichung ein menschliches
    Review (dokumentiert: wer, wann).
29. Inhalte sind strikt von Code getrennt: Seed-Inhalte liegen als strukturierte
    Dateien (YAML/JSON) mit festem Schema in `content/` und werden per Command
    importiert/validiert. Schema-Verstöße = Import-Fehler.
30. **Barrierefreiheit:** semantisches HTML, Tastaturbedienung, ausreichende
    Kontraste, Alt-Texte, sinnvolle Überschriften-Hierarchie. Ziel: WCAG 2.1 AA.
31. Mobile-first: Jede Seite funktioniert auf dem Smartphone (Azubis lernen
    unterwegs).

## F. Betrieb

32. **Backups:** automatisierte tägliche DB-Dumps (verschlüsselt, EU-Speicherort),
    Restore wird einmal pro Phase getestet. Code-Backup = Git-Remote.
33. **CI bei jedem Push/PR:** PHP-CS-Fixer (check), PHPStan, PHPUnit,
    `composer audit`, Build. Rote CI = kein Merge/Deploy.
34. **Deploys nur von grünem `main`**, reproduzierbar (Deployer), mit
    Migrations-Schritt und Rollback-Möglichkeit.

## G. Local-first, Klassen & Uploads

35. **Local-first, live-ready:** Entwicklung vorerst komplett lokal, aber von
    Tag 1 Produktivstandard (Sicherheit, Migrationen, Env-Konfiguration, keine
    Local-only-Abkürzungen). Live-Switch muss jederzeit ohne Code-Umbau möglich
    sein. Demo-Seeds/Demo-Accounts nur in dev/test, niemals in Prod.
36. **Verwaltete Azubi-Accounts (Klassen & Ausbildungsgruppen, Gruppe optional):**
    Datensparsamkeit – nur Name (bzw. Pseudonym) + Benutzername, keine E-Mail,
    keine Geburtsdaten. Einmal-Passwörter werden kryptografisch zufällig erzeugt,
    nur gehasht gespeichert und **nur einmal** dem Lehrer/Ausbilder angezeigt.
    Passwortwechsel beim ersten Login ist serverseitig erzwungen.
    Lehrer/Ausbilder können Passwörter zurücksetzen (neues Einmal-Passwort)
    und Accounts deaktivieren.
37. **Minderjährige:** Gruppen-Funktion (Schule/Betrieb) erst mit geklärter
    Rechtsgrundlage (Schule/Betrieb/Datenschutzbeauftragter) real einsetzen;
    bis dahin Demo-Daten. Manager-Übersichten zeigen nur Lernfortschritt,
    keine unnötigen Profile.
38. **Uploads sind niemals öffentlich.** Upload nur für **eingeloggte Nutzer**
    (beschlossen). Zugriff auf Uploads nur: Uploader selbst + berechtigte Rollen
    (Moderator/Lehrer/Admin), serverseitig erzwungen. Ablage außerhalb des
    Webroots, zufällige Dateinamen, keine direkten URLs.
39. **Upload-Validierung:** nur erlaubte Typen (JPG/PNG/WebP/PDF), MIME- UND
    Extension-Check, Größenlimit (Start: 10 MB), Rate-Limit + Kontingent pro
    Nutzer. Kein SVG, keine ausführbaren Dateien. **EXIF-Daten entfernen**
    (Standortdaten!). Virenscan (z. B. ClamAV) prüfen, sobald Uploads live gehen.
40. **Upload-Rechteklärung:** Uploader muss bestätigen, dass er die Rechte am
    Material hat bzw. es nutzen darf (keine IHK-Originale!), und dass keine
    personenbezogenen Daten Dritter (z. B. Schülernamen auf Klausuren) enthalten
    sind – UI-Hinweis: Namen vor Upload schwärzen.
41. **KI-Verarbeitung von Uploads (beschlossen: erst manuell, KI später):**
    KI-Einsatz erst nach Datenschutz-Entscheidung (ADR). Dann lokale Modelle
    (z. B. Ollama) bevorzugen; bei Cloud-APIs: EU-Anbieter, AVV und
    Anonymisierung der Uploads prüfen.
42. **Aus Uploads entstehende Aufgaben** durchlaufen denselben Workflow wie
    alle Inhalte: `source` kennzeichnen (ai/human), Review vor `published`,
    Erklärung + Musterlösung Pflicht. Upload bleibt privat archiviert.
43. **Einladungen (Account-Anlage per Arbeits-E-Mail):** Links sind signiert,
    einmalig, ablaufend (z. B. 7 Tage) und widerrufbar; Token nur gehasht
    speichern; Rate-Limit auf Einladungen. Firmen-E-Mails sind personenbezogene
    Daten → Rechtsgrundlage in der Datenschutzerklärung dokumentieren.
44. **Mastery-Transparenz:** Der Schwellenwert (Default 90 %) ist konfigurierbar;
    die Berechnung (beste Versuche, Pool-Abdeckung) ist für Azubis einsehbar.
    Keine versteckten Regeln; Änderungen am Aufgabenpool werden angezeigt.
    Mastery-Berechnung ist Unit-getestet.
45. **PWA/Offline (ab Phase 3):** Service-Worker-Cache enthält nur öffentliche
    Inhalte + eigene Daten des Nutzers – niemals private Uploads oder fremde
    personenbezogene Daten. Offline-Versuche werden erst serverseitig validiert
    gewertet (Server = Quelle der Wahrheit); Sync-Konzept vor Umsetzung.
    API-ready-Struktur: keine Client-only-Logik, die ein späteres API-Frontend
    unmöglich macht.
