# SymconWithings

> [!CAUTION]
> **Always back up your Symcon system before installing!**

[Deutsch](README.md) | **English**

IP-Symcon module for **Withings Sleep / Sleep Analyzer**: detects when a person **gets into and out of bed** – directly via the Withings API, **without IFTTT**.

Withings sends the events "in bed" (appli 50) and "out of bed" (appli 51) to a Symcon webhook. The module then sets an "In bed" variable per person and, optionally, any existing variables (e.g. the old IFTTT variables your events and scripts depend on).

## Features

- In bed / out of bed for any number of persons (one Withings login each)
- Own Boolean variable "Im Bett &lt;Name&gt;" per person
- Optional extra target variables per person – string gets "Ja"/"Nein", boolean true/false, integer/float 1/0
- OAuth2 login via a browser link, tokens are refreshed automatically
- Daily: refresh access and check/recreate subscriptions at Withings
- Late, older notifications are ignored
- Webhook is registered automatically

## Requirements

- IP-Symcon 8.1 or later
- **Symcon Connect** active (for the OAuth redirect)
- Withings Sleep / Sleep Analyzer set up in the Withings app
- A free developer account at [developer.withings.com](https://developer.withings.com)
- A public URL that answers `HEAD` with 200 (see [Relay](#withings-requires-head-relay))

## Create the Withings app

1. Sign in at [developer.withings.com](https://developer.withings.com) → **Public API integration** → new application ("Symcon").
2. **Callback / redirect URL:** your Connect URL plus webhook, e.g. `https://xxxx.ipmagic.de/hook/withings`. If you use a relay, add its URL as well.
3. Note **client ID** and **secret**.

## Installation

> **Important:** Back up your Symcon system before installing.

1. Console → **Core Instances → Modules → Add**
2. URL: `https://github.com/reblade69/SymconWithings`
3. Create instance: **Add object → Instance → "Withings Sleep (Bett-Erkennung)"**

## Instance settings

| Field | Meaning |
|---|---|
| Client-ID / Secret | from the Withings app |
| Webhook | default `/hook/withings`. No other module or script may use this address |
| Callback URL for notifications | empty = Connect URL + webhook. With a relay, its URL, e.g. `https://withings.example.com/` |
| Persons | one name per person. Several rows with the same name = several extra variables for that person |

The "Actions" area shows redirect URL, callback URL and, per person, the login state and **login link**.

## Logging in

1. Copy the person's login link from the instance and open it in a browser.
2. Sign in to Withings with that person's account, choose the profile, **Allow**.
3. "Anmeldung für … erfolgreich" appears; the "Status" variable shows the Withings user and "Abo aktiv".

## Variables

| Variable | Type | Content |
|---|---|---|
| Im Bett &lt;Name&gt; | Boolean | true = in bed |
| Status | String | last message with time |

## PHP functions

```php
WSS_Renew(int $InstanceID);                      // refresh access, check subscriptions
WSS_GetLoginURL(int $InstanceID, string $Name);  // login link for a person
WSS_ImportState(int $InstanceID, string $Json);  // import state from the old script
```

## Withings requires HEAD: relay

Withings checks the callback URL with a `HEAD` request before subscribing. The Symcon webhook does not answer `HEAD` reliably, so put a small relay in front that answers `HEAD` with 200 and forwards everything else to `/hook/withings`. Enter the relay URL as **Callback URL for notifications**. See the German README for an nginx Docker example; a Cloudflare Worker works too.

## Migrating from the script

1. Create the instance, enter client ID/secret, callback URL (as before) and persons (use the script's keys as names, e.g. "Alex" for `alex`; add the old "Im_Bett" variables as extra variables).
2. Import the script's state variable "Withings Zustand (intern)":
   `WSS_ImportState(<InstanceID>, GetValueString(<VariableID>));`
3. When applied, the instance takes over the webhook `/hook/withings`. Disable the script's weekly timer.

Rollback: delete the instance, point `/hook/withings` back to the script in WebHook Control and re-enable its timer.

## Troubleshooting

- The instance's **debug window** shows all API responses and notifications.
- "Token-Fehler": check the secret or log the person in again.
- "Abo … fehlgeschlagen": is the callback URL reachable from outside and does it answer `HEAD` with 200?
- "Meldung für unbekannten Withings-Benutzer": the person is not (or no longer) logged in.

## Changes

| Version | Change |
|---|---|
| 1.1.1 | Fixed: Symcon did not load version 1.1 because of a missing entry in `module.json`. |
| 1.1 | Requires Symcon 8.1. The webhook is registered with the Symcon function intended for it; the module no longer changes WebHook Control itself. Logins and variables are kept. Update via **Modules**, do not replace the files by hand. |
| 1.0 | First version |

## Origin

This module was developed by Reblade together with **Claude** (AI assistant by Anthropic).
Concept, testing on a real system and release are Reblade's; large parts of the code and documentation
were written by Claude.

## Disclaimer

Use this module **at your own risk**. The software is provided "as is", **without warranty of any
kind**, express or implied, including but not limited to the warranties of merchantability, fitness
for a particular purpose and non-infringement.

To the extent permitted by law, the authors accept **no liability** for any damage arising from the
use of, or inability to use, this module – such as crashes, malfunctions or data loss in IP-Symcon,
wrong, delayed or missing bed events, or automations triggered by them. This module is not a medical
device and is not suitable for monitoring people. Please back up your Symcon installation before
installing.

This is not an official product of Withings, Symcon GmbH or Anthropic. All trademarks belong to their
respective owners.
