<?php

declare(strict_types=1);

namespace Cc2562\Cap;

use Flarum\Settings\SettingsRepositoryInterface;

final class CapVerifier
{
    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    public function isConfigured(): bool
    {
        return $this->endpoint() !== '' && $this->secret() !== '';
    }

    public function endpoint(): string
    {
        return rtrim(trim((string) $this->settings->get('cc2562-cap.api_endpoint', '')), '/');
    }

    public function secret(): string
    {
        return trim((string) $this->settings->get('cc2562-cap.secret_key', ''));
    }

    /**
     * @param array<string, mixed>|null $account
     * @return array{ok: bool, verdict: string, event_id: ?string}
     */
    public function verify(string $token, ?array $account = null): array
    {
        $token = trim($token);
        if ($token === '' || strlen($token) > 4096) {
            return ['ok' => false, 'verdict' => 'invalid', 'event_id' => null];
        }

        $endpoint = $this->endpoint();
        $secret = $this->secret();
        if ($endpoint === '' || $secret === '') {
            return ['ok' => true, 'verdict' => 'allow', 'event_id' => null];
        }

        $url = str_ends_with($endpoint, '/siteverify') ? $endpoint : ($endpoint . '/siteverify');
        $body = [
            'secret' => $secret,
            'response' => $token,
        ];
        if ($account !== null && $account !== []) {
            $body['account'] = $account;
        }

        $payload = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($payload)) {
            return ['ok' => false, 'verdict' => 'invalid', 'event_id' => null];
        }

        $raw = $this->postJson($url, $payload, 8);
        if ($raw === null) {
            return ['ok' => false, 'verdict' => 'network_error', 'event_id' => null];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || ($decoded['success'] ?? false) !== true) {
            return ['ok' => false, 'verdict' => 'rejected', 'event_id' => null];
        }

        $verdict = strtolower((string) (
            $decoded['account']['verdict']
            ?? $decoded['data']['account']['verdict']
            ?? $decoded['verdict']
            ?? 'allow'
        ));
        $eventId = $decoded['data']['event_id'] ?? $decoded['event_id'] ?? null;
        $eventId = is_string($eventId) && $eventId !== '' ? $eventId : null;
        $stepupCode = $decoded['account']['stepup']['code']
            ?? $decoded['data']['account']['stepup']['code']
            ?? null;
        $stepupCode = is_string($stepupCode) && trim($stepupCode) !== '' ? trim($stepupCode) : null;

        if (in_array($verdict, ['block', 'deny'], true)) {
            return ['ok' => false, 'verdict' => $verdict, 'event_id' => $eventId, 'stepup_code' => null];
        }

        $challengeAction = $this->challengeAction();
        if ($challengeAction === 'block' && in_array($verdict, ['challenge', 'step_up'], true)) {
            return ['ok' => false, 'verdict' => $verdict, 'event_id' => $eventId, 'stepup_code' => null];
        }

        return ['ok' => true, 'verdict' => $verdict, 'event_id' => $eventId, 'stepup_code' => $stepupCode];
    }

    public function challengeAction(): string
    {
        $action = trim((string) $this->settings->get('cc2562-cap.challenge_action', ''));
        if (in_array($action, ['allow', 'email_otp', 'block'], true)) {
            return $action;
        }
        return (bool) $this->settings->get('cc2562-cap.block_on_challenge', false) ? 'block' : 'allow';
    }

    /**
     * 向 capd 的 /<site-key>/report 接口上报认证结果（succeeded / failed），用于更新账号风控画像。
     * 失败时静默忽略，绝不阻塞或影响正常登录/注册流程。
     *
     * @param array<string, mixed>|null $account
     */
    public function report(string $token, bool $success, ?array $account = null, ?string $eventId = null): void
    {
        $endpoint = $this->endpoint();
        $secret = $this->secret();
        $token = trim($token);
        if ($endpoint === '' || $secret === '' || $token === '') {
            return;
        }

        $base = str_ends_with($endpoint, '/siteverify')
            ? substr($endpoint, 0, -strlen('/siteverify'))
            : $endpoint;
        $url = rtrim($base, '/') . '/report';

        $body = [
            'secret' => $secret,
            'response' => $token,
            'status' => $success ? 'succeeded' : 'failed',
        ];
        if ($account !== null && $account !== []) {
            $body['account'] = $account;
        }
        if ($eventId !== null) {
            $body['event_id'] = $eventId;
        }

        $payload = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($payload)) {
            $this->postJson($url, $payload, 3);
        }
    }

    private function postJson(string $url, string $payload, int $timeout): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(4, $timeout),
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Accept: application/json',
                ],
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (!is_string($body) || $code < 200 || $code >= 500) {
                return null;
            }
            return $body;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
                'content' => $payload,
                'timeout' => $timeout,
                'ignore_errors' => true,
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        return is_string($body) ? $body : null;
    }
}
