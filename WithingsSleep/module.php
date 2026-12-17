<?php

declare(strict_types=1);

/**
 * Withings Sleep (Bett-Erkennung) für IP-Symcon
 *
 * Withings meldet "ins Bett" (appli 50) und "aus dem Bett" (appli 51)
 * per Webhook an Symcon. Pro Person setzt das Modul eine eigene
 * Variable "Im Bett" und auf Wunsch weitere vorhandene Variablen.
 */
class WithingsSleep extends IPSModule
{
    private const WEBHOOK_GUID = '{015A6EB8-D6E5-4B93-B496-0D3F77AE9FE1}';
    private const CONNECT_GUID = '{9486D575-BE8C-4ED8-B5B5-20930E26DE6F}';
    private const API = 'https://wbsapi.withings.net';
    private const SCOPE = 'user.info,user.activity,user.sleepevents';
    private const APPLIS = [50, 51];

    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyString('ClientID', '');
        $this->RegisterPropertyString('ClientSecret', '');
        $this->RegisterPropertyString('Hook', '/hook/withings');
        $this->RegisterPropertyString('CallbackURL', '');
        $this->RegisterPropertyString('Persons', '[]');
        $this->RegisterAttributeString('State', '{}');
        $this->RegisterVariableString('Status', 'Status', '', 99);
        $this->RegisterTimer('Renew', 0, 'WSS_Renew($_IPS[\'TARGET\']);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->RegisterMessage(0, IPS_KERNELSTARTED);

        $pos = 1;
        foreach ($this->persons() as $key => $p) {
            $this->RegisterVariableBoolean($this->ident($key), 'Im Bett ' . $p['name'], '', $pos++);
        }
        if (IPS_GetKernelRunlevel() == KR_READY) {
            $this->registerHook($this->ReadPropertyString('Hook'));
        }
        $ok = $this->ReadPropertyString('ClientID') !== '' && $this->ReadPropertyString('ClientSecret') !== '';
        $this->SetStatus($ok ? 102 : 104);
        $this->SetTimerInterval('Renew', $ok ? 24 * 3600 * 1000 : 0);
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message == IPS_KERNELSTARTED) {
            $this->registerHook($this->ReadPropertyString('Hook'));
        }
    }

    public function GetConfigurationForm()
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        $s = $this->state();
        $this->save($s);
        $form['actions'][] = ['type' => 'Label', 'caption' => 'Redirect-URL für die Withings-App: ' . $this->redirect()];
        $form['actions'][] = ['type' => 'Label', 'caption' => 'Callback-URL für Meldungen: ' . $this->callback($s)];
        foreach ($this->persons() as $key => $p) {
            $u = $s['users'][$key] ?? null;
            $form['actions'][] = ['type' => 'Label', 'caption' => $p['name'] . ': '
                . ($u ? 'angemeldet (Withings-Benutzer ' . $u['userid'] . ')' : 'noch nicht angemeldet')
                . ' – Anmelde-Link: ' . $this->GetLoginURL($p['name'])];
        }
        return json_encode($form);
    }

    // ------------------------------------------------------------------
    // Öffentliche Funktionen

    /** Anmelde-Link für eine Person (im Browser öffnen). */
    public function GetLoginURL(string $Name): string
    {
        $s = $this->state();
        $this->save($s);
        return $this->base() . $this->ReadPropertyString('Hook') . '?login=' . rawurlencode(strtolower(trim($Name))) . '&k=' . $s['token'];
    }

    /** Zugang erneuern und Abos prüfen (läuft täglich automatisch). */
    public function Renew()
    {
        $this->locked(function () {
            $s = $this->state();
            foreach (array_keys($s['users']) as $key) {
                $s['users'][$key]['expires'] = 0; // Refresh erzwingen
                if (!$this->subscribe($s, $key)) {
                    $this->status("Erneuerung für $key fehlgeschlagen – bitte neu anmelden");
                }
            }
            $this->save($s);
        });
    }

    /**
     * Zustand aus dem früheren Skript übernehmen (Inhalt der Variable
     * "Withings Zustand (intern)"), damit keine neue Anmeldung nötig ist.
     */
    public function ImportState(string $Json)
    {
        $in = json_decode($Json, true);
        if (!is_array($in) || empty($in['token'])) {
            echo 'Ungültiger Zustand';
            return;
        }
        $this->locked(function () use ($in) {
            $s = $this->state();
            $s['token'] = $in['token'];
            foreach ($in['users'] ?? [] as $key => $u) {
                $s['users'][strtolower((string) $key)] = $u;
            }
            $this->save($s);
        });
        $this->status('Zustand übernommen: ' . implode(', ', array_keys($in['users'] ?? [])));
    }

    // ------------------------------------------------------------------
    // Webhook

    protected function ProcessHookData()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
            return; // Prüfung durch Withings: 200 ohne Inhalt
        }
        $this->locked(function () {
            $this->hook();
        });
    }

    private function hook()
    {
        $s = $this->state();
        $persons = $this->persons();

        // 1) Meldung von Withings
        if (isset($_GET['n'])) {
            if (!hash_equals($s['token'], (string) $_GET['n'])) {
                http_response_code(404);
                return;
            }
            echo 'OK';
            $appli = (int) ($_POST['appli'] ?? 0);
            $userid = (string) ($_POST['userid'] ?? '');
            $date = (int) ($_POST['date'] ?? time());
            $this->SendDebug('Meldung', json_encode($_POST), 0);
            if (!in_array($appli, self::APPLIS) || $userid === '') {
                return;
            }
            foreach ($s['users'] as $key => $u) {
                if ((string) ($u['userid'] ?? '') !== $userid) {
                    continue;
                }
                if ($date < ($u['last'] ?? 0)) {
                    return; // ältere Meldung
                }
                $s['users'][$key]['last'] = $date;
                $this->save($s);
                $this->setBed($key, $persons[$key] ?? null, $appli == 50);
                $name = $persons[$key]['name'] ?? ucfirst($key);
                $this->status($name . ($appli == 50 ? ' ins Bett' : ' aus dem Bett') . ' (' . date('H:i', $date) . ')');
                return;
            }
            $this->status("Meldung für unbekannten Withings-Benutzer $userid");
            return;
        }

        // 2) Anmeldung starten
        if (isset($_GET['login'])) {
            $key = strtolower((string) $_GET['login']);
            if (!isset($persons[$key]) || !hash_equals($s['token'], (string) ($_GET['k'] ?? ''))) {
                http_response_code(404);
                return;
            }
            if ($this->GetStatus() != 102) {
                echo 'Client-ID und Secret fehlen in der Instanz.';
                return;
            }
            $s['pending'] = ['state' => bin2hex(random_bytes(12)), 'person' => $key, 'time' => time()];
            $this->save($s);
            header('Location: https://account.withings.com/oauth2_user/authorize2?' . http_build_query([
                'response_type' => 'code', 'client_id' => $this->ReadPropertyString('ClientID'), 'scope' => self::SCOPE,
                'redirect_uri'  => $this->redirect(), 'state' => $s['pending']['state'], ]));
            http_response_code(302);
            return;
        }

        // 3) Rückkehr von Withings mit Code
        if (isset($_GET['code'], $_GET['state'])) {
            $pd = $s['pending'] ?? null;
            if (!$pd || !hash_equals($pd['state'], (string) $_GET['state']) || time() - $pd['time'] > 900) {
                echo 'Anmeldung ungültig oder abgelaufen. Bitte den Anmelde-Link neu öffnen.';
                return;
            }
            unset($s['pending']);
            $t = $this->token(['grant_type' => 'authorization_code', 'code' => (string) $_GET['code'], 'redirect_uri' => $this->redirect()]);
            if (!$t) {
                $this->save($s);
                echo 'Anmeldung fehlgeschlagen, siehe Variable "Status".';
                return;
            }
            $key = $pd['person'];
            $s['users'][$key] = $t;
            $ok = $this->subscribe($s, $key);
            $this->save($s);
            $name = $persons[$key]['name'] ?? ucfirst($key);
            $this->status("$name angemeldet (Withings-Benutzer {$t['userid']})" . ($ok ? ', Abo aktiv' : ', Abo fehlgeschlagen'));
            echo $ok ? "Anmeldung für $name erfolgreich. Fenster kann geschlossen werden."
                     : 'Angemeldet, aber das Abo hat nicht geklappt. Siehe Variable "Status".';
            return;
        }

        echo 'OK';
    }

    // ------------------------------------------------------------------
    // Hilfsfunktionen

    /** key => ['name' => ..., 'vars' => [IDs]] */
    private function persons(): array
    {
        $out = [];
        foreach (json_decode($this->ReadPropertyString('Persons'), true) ?: [] as $row) {
            $name = trim((string) ($row['Name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $key = strtolower($name);
            $out[$key]['name'] = $out[$key]['name'] ?? $name;
            $out[$key]['vars'] = $out[$key]['vars'] ?? [];
            if (($row['VariableID'] ?? 0) > 0) {
                $out[$key]['vars'][] = (int) $row['VariableID'];
            }
        }
        return $out;
    }

    private function ident(string $key): string
    {
        return 'Bed_' . preg_replace('/[^A-Za-z0-9]/', '_', $key);
    }

    private function setBed(string $key, ?array $p, bool $inBed)
    {
        if ($p === null) {
            return;
        }
        $this->SetValue($this->ident($key), $inBed);
        foreach ($p['vars'] as $vid) {
            if (!IPS_VariableExists($vid)) {
                continue;
            }
            switch (IPS_GetVariable($vid)['VariableType']) {
                case 0: SetValueBoolean($vid, $inBed); break;
                case 1: SetValueInteger($vid, $inBed ? 1 : 0); break;
                case 2: SetValueFloat($vid, $inBed ? 1 : 0); break;
                default: SetValueString($vid, $inBed ? 'Ja' : 'Nein');
            }
        }
    }

    private function locked(callable $fn)
    {
        $sem = 'WSS_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($sem, 10000)) {
            return;
        }
        try {
            $fn();
        } finally {
            IPS_SemaphoreLeave($sem);
        }
    }

    private function state(): array
    {
        $s = json_decode($this->ReadAttributeString('State'), true);
        if (!is_array($s)) {
            $s = [];
        }
        if (empty($s['token'])) {
            $s['token'] = bin2hex(random_bytes(16));
        }
        $s['users'] = $s['users'] ?? [];
        return $s;
    }

    private function save(array $s)
    {
        $this->WriteAttributeString('State', json_encode($s));
    }

    private function status(string $text)
    {
        $this->SetValue('Status', date('d.m.Y H:i') . ' ' . $text);
        $this->LogMessage($text, KL_MESSAGE);
    }

    private function base(): string
    {
        foreach (IPS_GetInstanceListByModuleID(self::CONNECT_GUID) as $cc) {
            $u = @CC_GetURL($cc);
            if (is_string($u) && $u !== '') {
                return rtrim($u, '/');
            }
        }
        return '';
    }

    private function redirect(): string
    {
        return $this->base() . $this->ReadPropertyString('Hook');
    }

    private function callback(array $s): string
    {
        $cb = trim($this->ReadPropertyString('CallbackURL'));
        if ($cb === '') {
            $cb = $this->redirect();
        }
        return $cb . (strpos($cb, '?') === false ? '?' : '&') . 'n=' . $s['token'];
    }

    private function post(string $url, array $data, string $bearer = ''): array
    {
        $ch = curl_init($url);
        $h = ['Content-Type: application/x-www-form-urlencoded'];
        if ($bearer !== '') {
            $h[] = 'Authorization: Bearer ' . $bearer;
        }
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, ]);
        $r = curl_exec($ch);
        curl_close($ch);
        $this->SendDebug('API ' . ($data['action'] ?? ''), (string) $r, 0);
        $j = json_decode((string) $r, true);
        return is_array($j) ? $j : ['status' => -1, 'error' => 'keine Antwort'];
    }

    private function token(array $params): ?array
    {
        $r = $this->post(self::API . '/v2/oauth2', $params + ['action' => 'requesttoken',
            'client_id' => $this->ReadPropertyString('ClientID'), 'client_secret' => $this->ReadPropertyString('ClientSecret'), ]);
        if (($r['status'] ?? -1) !== 0) {
            $this->status('Token-Fehler: ' . json_encode($r));
            return null;
        }
        $b = $r['body'];
        return ['userid' => (string) $b['userid'], 'access' => $b['access_token'], 'refresh' => $b['refresh_token'],
            'expires' => time() + (int) $b['expires_in'] - 300, ];
    }

    private function access(array &$s, string $key): ?string
    {
        $u = $s['users'][$key] ?? null;
        if (!$u) {
            return null;
        }
        if (time() < ($u['expires'] ?? 0)) {
            return $u['access'];
        }
        $t = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $u['refresh']]);
        if (!$t) {
            return null;
        }
        $s['users'][$key] = array_merge($u, $t);
        $this->save($s); // neuen Refresh-Token sofort sichern
        return $t['access'];
    }

    private function subscribe(array &$s, string $key): bool
    {
        $a = $this->access($s, $key);
        if (!$a) {
            return false;
        }
        $cb = $this->callback($s);
        $list = $this->post(self::API . '/notify', ['action' => 'list'], $a);
        $have = [];
        foreach ($list['body']['profiles'] ?? [] as $pr) {
            if (($pr['callbackurl'] ?? '') === $cb) {
                $have[] = (int) $pr['appli'];
            }
        }
        $ok = true;
        foreach (self::APPLIS as $ap) {
            if (in_array($ap, $have)) {
                continue;
            }
            $r = $this->post(self::API . '/notify', ['action' => 'subscribe', 'callbackurl' => $cb, 'appli' => $ap], $a);
            if (($r['status'] ?? -1) !== 0) {
                $ok = false;
                $this->status("Abo $ap für $key fehlgeschlagen: " . json_encode($r));
            }
        }
        return $ok;
    }

    private function registerHook(string $hook)
    {
        $ids = IPS_GetInstanceListByModuleID(self::WEBHOOK_GUID);
        if (count($ids) == 0) {
            return;
        }
        $hooks = json_decode(IPS_GetProperty($ids[0], 'Hooks'), true) ?: [];
        foreach ($hooks as $i => $h) {
            if ($h['Hook'] == $hook) {
                if ($h['TargetID'] == $this->InstanceID) {
                    return;
                }
                $hooks[$i]['TargetID'] = $this->InstanceID;
                IPS_SetProperty($ids[0], 'Hooks', json_encode($hooks));
                IPS_ApplyChanges($ids[0]);
                return;
            }
        }
        $hooks[] = ['Hook' => $hook, 'TargetID' => $this->InstanceID];
        IPS_SetProperty($ids[0], 'Hooks', json_encode($hooks));
        IPS_ApplyChanges($ids[0]);
    }
}
