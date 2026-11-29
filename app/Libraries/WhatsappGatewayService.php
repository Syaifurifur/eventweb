<?php

namespace App\Libraries;

use App\Models\SystemSettingModel;

class WhatsappGatewayService
{
    public const SETTING_KEY = 'crm_wa_gateway_settings_json';

    public static function getSettings(): array
    {
        $raw = SystemSettingModel::getSetting(self::SETTING_KEY, '{}');
        $stored = json_decode((string) $raw, true);
        if (! is_array($stored)) {
            $stored = [];
        }

        $secret = trim((string) ($stored['webhook_secret'] ?? ''));
        if ($secret === '') {
            $secret = 'evhub_wa_' . substr(hash('sha256', (string) config('app.key', 'eventhub-wa-secret')), 0, 24);
        }

        $provider = strtolower(trim((string) ($stored['provider'] ?? 'waha')));
        if (! in_array($provider, ['waha', 'evolution', 'fonnte'], true)) {
            $provider = 'waha';
        }

        return [
            'enabled' => ! empty($stored['enabled']),
            'provider' => $provider,
            'base_url' => rtrim(trim((string) ($stored['base_url'] ?? '')), '/'),
            'api_key' => trim((string) ($stored['api_key'] ?? '')),
            'session_name' => trim((string) ($stored['session_name'] ?? 'default')) ?: 'default',
            'webhook_secret' => $secret,
            'webhook_url' => site_url('crm/whatsapp/webhook?token=' . urlencode($secret)),
        ];
    }

    public static function saveSettings(array $input): array
    {
        $current = self::getSettings();
        $provider = strtolower(trim((string) ($input['provider'] ?? $current['provider'])));
        if (! in_array($provider, ['waha', 'evolution', 'fonnte'], true)) {
            $provider = 'waha';
        }

        $secret = trim((string) ($input['webhook_secret'] ?? $current['webhook_secret']));
        if ($secret === '') {
            $secret = $current['webhook_secret'];
        }

        $data = [
            'enabled' => ! empty($input['enabled']),
            'provider' => $provider,
            'base_url' => rtrim(trim((string) ($input['base_url'] ?? '')), '/'),
            'api_key' => trim((string) ($input['api_key'] ?? '')),
            'session_name' => trim((string) ($input['session_name'] ?? 'default')) ?: 'default',
            'webhook_secret' => $secret,
        ];

        SystemSettingModel::setSetting(
            self::SETTING_KEY,
            json_encode($data, JSON_UNESCAPED_UNICODE),
            'Konfigurasi WhatsApp Gateway 2-Arah (WAHA / Evolution API / Fonnte) untuk sinkronisasi otomatis chat CRM'
        );

        return self::getSettings();
    }

    public static function isEnabled(): bool
    {
        $cfg = self::getSettings();

        return $cfg['enabled'] && ($cfg['base_url'] !== '' || $cfg['provider'] === 'fonnte');
    }

    public static function normalizePhone(string $raw): string
    {
        $beforeAt = explode('@', trim($raw))[0];
        $digits = preg_replace('/\D+/', '', $beforeAt) ?? '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }

        return $digits;
    }

    public static function sendText(string $phone, string $message): array
    {
        $cfg = self::getSettings();
        if (! $cfg['enabled']) {
            return ['ok' => false, 'message' => 'WA Gateway belum diaktifkan.', 'http_code' => 0];
        }

        $target = self::normalizePhone($phone);
        if ($target === '') {
            return ['ok' => false, 'message' => 'Nomor WhatsApp tujuan tidak valid.', 'http_code' => 0];
        }

        if ($cfg['provider'] === 'fonnte') {
            $url = ($cfg['base_url'] !== '' ? $cfg['base_url'] : 'https://api.fonnte.com') . '/send';
            $headers = [];
            if ($cfg['api_key'] !== '') {
                $headers[] = 'Authorization: ' . $cfg['api_key'];
            }

            return self::httpRequest('POST', $url, $headers, http_build_query([
                'target' => $target,
                'message' => $message,
            ]));
        }

        if ($cfg['base_url'] === '') {
            return ['ok' => false, 'message' => 'Base URL WA Gateway belum diisi.', 'http_code' => 0];
        }

        if ($cfg['provider'] === 'evolution') {
            $url = $cfg['base_url'] . '/message/sendText/' . rawurlencode($cfg['session_name']);
            $headers = ['Content-Type: application/json'];
            if ($cfg['api_key'] !== '') {
                $headers[] = 'apikey: ' . $cfg['api_key'];
            }

            return self::httpRequest('POST', $url, $headers, json_encode([
                'number' => $target,
                'text' => $message,
            ], JSON_UNESCAPED_UNICODE));
        }

        // Default: WAHA (WhatsApp HTTP API)
        $url = $cfg['base_url'] . '/api/sendText';
        $headers = ['Content-Type: application/json'];
        if ($cfg['api_key'] !== '') {
            $headers[] = 'X-Api-Key: ' . $cfg['api_key'];
        }

        return self::httpRequest('POST', $url, $headers, json_encode([
            'session' => $cfg['session_name'],
            'chatId' => $target . '@c.us',
            'text' => $message,
        ], JSON_UNESCAPED_UNICODE));
    }

    public static function testConnection(): array
    {
        $cfg = self::getSettings();

        if ($cfg['provider'] === 'fonnte') {
            $url = ($cfg['base_url'] !== '' ? $cfg['base_url'] : 'https://api.fonnte.com') . '/device';
            $headers = $cfg['api_key'] !== '' ? ['Authorization: ' . $cfg['api_key']] : [];

            return self::httpRequest('POST', $url, $headers, '');
        }

        if ($cfg['base_url'] === '') {
            return ['ok' => false, 'message' => 'Base URL WA Gateway wajib diisi sebelum tes koneksi.', 'http_code' => 0];
        }

        if ($cfg['provider'] === 'evolution') {
            $url = $cfg['base_url'] . '/instance/connectionState/' . rawurlencode($cfg['session_name']);
            $headers = $cfg['api_key'] !== '' ? ['apikey: ' . $cfg['api_key']] : [];

            return self::httpRequest('GET', $url, $headers);
        }

        $url = $cfg['base_url'] . '/api/sessions/' . rawurlencode($cfg['session_name']);
        $headers = $cfg['api_key'] !== '' ? ['X-Api-Key: ' . $cfg['api_key']] : [];

        return self::httpRequest('GET', $url, $headers);
    }

    public static function parseWebhookPayload(array $payload): ?array
    {
        if ($payload === []) {
            return null;
        }

        // 1. WAHA webhook format: { event: "message"|"message.any", payload: { from, to, fromMe, body, _data: { notifyName } } }
        if (isset($payload['payload']) && is_array($payload['payload'])) {
            $event = strtolower(trim((string) ($payload['event'] ?? 'message')));
            if (! in_array($event, ['message', 'message.any'], true)) {
                return null;
            }

            $msg = $payload['payload'];
            $fromMe = ! empty($msg['fromMe']);
            $peerJid = $fromMe ? (string) ($msg['to'] ?? $msg['chatId'] ?? '') : (string) ($msg['from'] ?? $msg['chatId'] ?? '');
            if ($peerJid === '' || str_contains($peerJid, '@g.us') || str_contains($peerJid, 'status@broadcast') || str_contains($peerJid, '@newsletter')) {
                return null;
            }

            $body = trim((string) ($msg['body'] ?? ($msg['text'] ?? '')));
            if ($body === '') {
                return null;
            }

            $phone = self::normalizePhone($peerJid);
            if ($phone === '') {
                return null;
            }

            $notifyName = trim((string) ($msg['_data']['notifyName'] ?? ($msg['pushName'] ?? '')));

            return [
                'phone' => $phone,
                'sender_type' => $fromMe ? 'agent' : 'student',
                'sender_name' => $notifyName,
                'message' => $body,
            ];
        }

        // 2. Evolution API webhook format: { event: "messages.upsert", data: { key: { remoteJid, fromMe }, pushName, message: { conversation | extendedTextMessage: { text } } } }
        if (isset($payload['data']['key']) && is_array($payload['data']['key'])) {
            $event = strtolower(trim((string) ($payload['event'] ?? 'messages.upsert')));
            if (! str_contains($event, 'messages')) {
                return null;
            }

            $data = $payload['data'];
            $remoteJid = (string) ($data['key']['remoteJid'] ?? '');
            if ($remoteJid === '' || str_contains($remoteJid, '@g.us') || str_contains($remoteJid, 'status@broadcast')) {
                return null;
            }

            $fromMe = ! empty($data['key']['fromMe']);
            $msgContent = $data['message'] ?? [];
            $body = trim((string) (
                $msgContent['conversation']
                ?? $msgContent['extendedTextMessage']['text']
                ?? $msgContent['imageMessage']['caption']
                ?? $msgContent['videoMessage']['caption']
                ?? ''
            ));
            if ($body === '') {
                return null;
            }

            $phone = self::normalizePhone($remoteJid);
            if ($phone === '') {
                return null;
            }

            return [
                'phone' => $phone,
                'sender_type' => $fromMe ? 'agent' : 'student',
                'sender_name' => trim((string) ($data['pushName'] ?? '')),
                'message' => $body,
            ];
        }

        // 3. Fonnte webhook format: { sender, message, name, ... }
        if (isset($payload['sender']) && isset($payload['message'])) {
            $rawSender = (string) $payload['sender'];
            if (str_contains($rawSender, '@g.us')) {
                return null;
            }
            $body = trim((string) $payload['message']);
            $phone = self::normalizePhone($rawSender);
            if ($body === '' || $phone === '') {
                return null;
            }

            return [
                'phone' => $phone,
                'sender_type' => 'student',
                'sender_name' => trim((string) ($payload['name'] ?? '')),
                'message' => $body,
            ];
        }

        return null;
    }

    private static function httpRequest(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        if (! function_exists('curl_init')) {
            return ['ok' => false, 'message' => 'Ekstensi PHP cURL tidak tersedia.', 'http_code' => 0];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        if ($method === 'POST' && $body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false) {
            return ['ok' => false, 'message' => 'Gagal menghubungi gateway: ' . $err, 'http_code' => $httpCode];
        }

        $ok = $httpCode >= 200 && $httpCode < 300;
        $decoded = json_decode((string) $resp, true);
        $detail = is_array($decoded)
            ? (string) ($decoded['message'] ?? ($decoded['status'] ?? ($decoded['error'] ?? ('HTTP ' . $httpCode))))
            : ('HTTP ' . $httpCode);

        return [
            'ok' => $ok,
            'message' => $ok ? ('Terhubung (' . $detail . ')') : ('Gateway merespons error HTTP ' . $httpCode . ': ' . $detail),
            'http_code' => $httpCode,
            'raw' => $resp,
        ];
    }
}
