# SymconWithings

> [!CAUTION]
> **Vor der Installation unbedingt ein Backup des Symcon-Systems erstellen!**

**Deutsch** | [English](README.en.md)

IP-Symcon-Modul für **Withings Sleep / Sleep Analyzer**: Erkennt, wann eine Person **ins Bett geht und wieder aufsteht** – direkt über die Withings-API, **ohne IFTTT**.

Withings schickt die Ereignisse „ins Bett“ (appli 50) und „aus dem Bett“ (appli 51) per Webhook an Symcon. Das Modul setzt daraufhin pro Person eine Variable „Im Bett“ und auf Wunsch zusätzlich beliebige vorhandene Variablen (z. B. die alten IFTTT-Variablen, an denen Ereignisse und Skripte hängen).

---

## Inhalt

1. [Funktionen](#funktionen)
2. [Voraussetzungen](#voraussetzungen)
3. [Withings-App anlegen](#withings-app-anlegen)
4. [Installation in Symcon](#installation-in-symcon)
5. [Einstellungen der Instanz](#einstellungen-der-instanz)
6. [Personen anmelden](#personen-anmelden)
7. [Variablen](#variablen)
8. [PHP-Befehle](#php-befehle)
9. [Withings verlangt HEAD: Relais](#withings-verlangt-head-relais)
10. [Umstieg vom Skript](#umstieg-vom-skript)
11. [Fehlersuche](#fehlersuche)
12. [Änderungen](#änderungen)
13. [Entstehung](#entstehung)
14. [Haftungsausschluss](#haftungsausschluss)

---

## Funktionen

- Ins Bett / aus dem Bett für beliebig viele Personen (je eine Withings-Anmeldung)
- Eigene Variable „Im Bett &lt;Name&gt;“ (Boolean) je Person
- Optional: zusätzliche vorhandene Variablen je Person beschreiben – String bekommt „Ja“/„Nein“, Boolean true/false, Integer/Float 1/0
- Anmeldung (OAuth2) per Link im Browser, Tokens werden automatisch erneuert
- Täglich: Zugang erneuern und Abos bei Withings prüfen/neu anlegen
- Ältere, verspätet eintreffende Meldungen werden ignoriert
- Webhook wird automatisch angemeldet

## Voraussetzungen

- IP-Symcon ab 8.1
- **Symcon Connect** aktiv (für die Anmelde-Rückleitung von Withings)
- Withings Sleep / Sleep Analyzer, eingerichtet in der Withings-App
- Ein kostenloses Entwicklerkonto auf [developer.withings.com](https://developer.withings.com)
- Eine öffentlich erreichbare Adresse, die auf `HEAD` mit 200 antwortet (siehe [Relais](#withings-verlangt-head-relais))

## Withings-App anlegen

1. Auf [developer.withings.com](https://developer.withings.com) anmelden → **Public API integration** → neue Anwendung („Symcon“).
2. **Callback URL / Redirect URL:** die Connect-Adresse plus Webhook, z. B. `https://xxxx.ipmagic.de/hook/withings`. Wenn ein Relais genutzt wird, dessen Adresse zusätzlich eintragen.
3. **Client-ID** und **Secret** notieren.

## Installation in Symcon

> **Wichtig:** Vor der Installation ein Backup des Symcon-Systems anlegen.

1. Konsole öffnen → **Kern Instanzen → Modules → Hinzufügen**
2. Adresse eintragen: `https://github.com/reblade69/SymconWithings`
3. Instanz anlegen: **Objekt hinzufügen → Instanz → „Withings Sleep (Bett-Erkennung)“**

Update: in **Modules** beim Eintrag auf „Aktualisieren“ klicken. Die Dateien nicht von Hand austauschen, sonst lädt Symcon das Modul nicht richtig neu.

## Einstellungen der Instanz

| Feld | Bedeutung |
|---|---|
| Client-ID / Secret | aus der Withings-App |
| Webhook | Standard `/hook/withings`. Die Adresse darf kein anderes Modul oder Skript benutzen |
| Callback-URL für Meldungen | leer = Connect-Adresse + Webhook. Bei Relais dessen Adresse, z. B. `https://withings.example.com/` |
| Personen | Name je Person. Mehrere Zeilen mit gleichem Namen = mehrere Zusatzvariablen für dieselbe Person |

Im Bereich „Aktionen“ zeigt die Instanz Redirect-URL, Callback-URL und für jede Person den Anmeldestatus mit **Anmelde-Link**.

## Personen anmelden

1. Anmelde-Link der Person aus der Instanz kopieren und im Browser öffnen.
2. Bei Withings mit dem Konto der Person anmelden, Profil wählen, **Erlauben**.
3. Es erscheint „Anmeldung für … erfolgreich“. Die Variable „Status“ zeigt den Withings-Benutzer und „Abo aktiv“.

## Variablen

| Variable | Typ | Inhalt |
|---|---|---|
| Im Bett &lt;Name&gt; | Boolean | true = im Bett |
| Status | String | letzte Meldung mit Uhrzeit |

## PHP-Befehle

```php
WSS_Renew(int $InstanzID);                       // Zugang erneuern, Abos prüfen
WSS_GetLoginURL(int $InstanzID, string $Name);   // Anmelde-Link einer Person
WSS_ImportState(int $InstanzID, string $Json);   // Zustand aus dem alten Skript übernehmen
```

## Withings verlangt HEAD: Relais

Withings prüft die Callback-Adresse vor dem Abo mit einem `HEAD`-Aufruf. Der Symcon-Webhook beantwortet `HEAD` nicht zuverlässig. Deshalb ein kleines Relais davor schalten, das `HEAD` selbst mit 200 beantwortet und alles andere an `/hook/withings` weiterreicht. Die Adresse des Relais kommt in **Callback-URL für Meldungen**.

Beispiel mit nginx (Docker, z. B. auf einer Synology hinter dem Reverse Proxy):

```yaml
services:
  withings-relay:
    image: nginx:alpine
    restart: unless-stopped
    ports: ["18125:80"]
    command:
      - /bin/sh
      - -c
      - |
        cat > /etc/nginx/conf.d/default.conf <<'CONF'
        server {
          listen 80;
          location = / {
            if ($$request_method = HEAD) { return 200; }
            proxy_pass http://SYMCON-IP:3777/hook/withings;
            proxy_set_header Host SYMCON-IP:3777;
          }
          location / { return 404; }
        }
        CONF
        exec nginx -g 'daemon off;'
```

Alternative: ein Cloudflare Worker, der `HEAD` mit 200 beantwortet und den Rest an die Connect-Adresse weiterreicht.

## Umstieg vom Skript

Wer bisher das Skript „Withings Sleep (direkt)“ nutzt, muss sich nicht neu anmelden:

1. Instanz anlegen, Client-ID/Secret, Callback-URL (wie bisher) und Personen eintragen. Als Name denselben Schlüssel wie im Skript nehmen (z. B. „Alex“ für `alex`), die alten „Im_Bett“-Variablen als Zusatzvariablen.
2. Inhalt der Skript-Variable „Withings Zustand (intern)“ übernehmen:
   `WSS_ImportState(<InstanzID>, GetValueString(<VariablenID>));`
3. Die Instanz übernimmt beim Übernehmen der Einstellungen den Webhook `/hook/withings`. Den Wochen-Timer des Skripts deaktivieren.

Zurück: die Instanz löschen, im WebHook Control `/hook/withings` wieder auf das Skript stellen und dessen Timer aktivieren.

## Fehlersuche

- **Debug-Fenster** der Instanz zeigt alle API-Antworten und Meldungen.
- „Token-Fehler“ im Status: Secret prüfen oder Person neu anmelden.
- „Abo … fehlgeschlagen“: Callback-URL von außen erreichbar? Antwortet sie auf `HEAD` mit 200?
- „Meldung für unbekannten Withings-Benutzer“: Person ist nicht (mehr) angemeldet.

## Änderungen

| Version | Änderung |
|---|---|
| 1.1.1 | Fehler behoben: Symcon hat Version 1.1 wegen einer fehlenden Angabe in `module.json` nicht geladen. |
| 1.1 | Benötigt Symcon 8.1. Der Webhook wird über die dafür vorgesehene Symcon-Funktion angemeldet, das Modul ändert das WebHook Control nicht mehr selbst. Anmeldungen und Variablen bleiben erhalten. |
| 1.0 | Erste Version |

## Entstehung

Dieses Modul wurde von Reblade gemeinsam mit **Claude** (KI-Assistent von Anthropic) entwickelt.
Konzept, Tests auf dem eigenen System und Freigabe liegen bei Reblade; große Teile des Codes und der
Dokumentation hat Claude geschrieben.

## Haftungsausschluss

Die Nutzung dieses Moduls erfolgt **auf eigene Gefahr**. Die Software wird „wie besehen“ (*as is*)
bereitgestellt, **ohne jede Gewährleistung oder Garantie**, weder ausdrücklich noch stillschweigend,
insbesondere nicht für Funktionsfähigkeit, Fehlerfreiheit oder Eignung für einen bestimmten Zweck.

Soweit gesetzlich zulässig, übernehmen die Autoren **keine Haftung** für Schäden jeglicher Art, die
aus der Nutzung oder Nichtnutzung des Moduls entstehen – etwa Abstürze, Fehlfunktionen oder
Datenverlust in IP-Symcon, falsche, verspätete oder ausbleibende Bett-Meldungen oder daraus ausgelöste
Automationen. Das Modul ist kein Medizinprodukt und nicht zur Überwachung von Personen geeignet. Bitte
vor der Installation ein Backup der Symcon-Installation anlegen.

Dies ist kein offizielles Produkt von Withings, der Symcon GmbH oder von Anthropic.
Alle genannten Marken gehören ihren jeweiligen Inhabern.
