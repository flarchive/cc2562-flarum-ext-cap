<?php

declare(strict_types=1);

namespace Cc2562\Cap;

use Flarum\Http\RequestUtil;
use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\SettingsRepositoryInterface;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CapMiddleware implements MiddlewareInterface
{
    /** @var array<string, bool> */
    private static array $verifiedInRequest = [];

    public function __construct(
        private SettingsRepositoryInterface $settings,
        private CapVerifier $verifier,
        private ChallengeManager $challenges,
        private TranslatorInterface $translator
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$this->verifier->isConfigured()) {
            return $handler->handle($request);
        }

        $scene = $this->detectScene($request);
        if ($scene === null) {
            return $handler->handle($request);
        }

        // Flarum 的 /login 和 /register 会在同一 PHP 请求内二次分发内部 API 子请求（/api/token、/api/users），
        // 外层已完成校验的场景直接放行，避免一次性 Cap 令牌被重复校验导致失败。
        if (!empty(self::$verifiedInRequest[$scene])) {
            return $handler->handle($request);
        }

        if (!$this->enabled('enable_' . $scene)) {
            return $handler->handle($request);
        }

        $actor = RequestUtil::getActor($request);
        if (in_array($scene, ['post', 'search'], true)
            && $this->enabled('bypass_admin')
            && $actor->exists
            && $actor->isAdmin()
        ) {
            return $handler->handle($request);
        }

        $accountPayload = $this->buildAccountPayload($request, $scene);

        // 若登录请求已携带邮箱二次验证码，直接核验一次性 OTP 并放行
        if ($scene === 'login') {
            $challengeId = trim($request->getHeaderLine('X-Cap-Challenge-Id'));
            $otpCode = trim($request->getHeaderLine('X-Cap-Otp'));
            if ($challengeId !== '' || $otpCode !== '') {
                $body = $request->getParsedBody();
                $ident = is_array($body) ? (string) ($body['identification'] ?? '') : '';
                if (!$this->challenges->verifyOtp($challengeId, $otpCode, $ident)) {
                    return new JsonResponse([
                        'errors' => [[
                            'status' => '422',
                            'code' => 'cap_otp_invalid',
                            'detail' => $this->translator->trans('cc2562-cap.forum.otp_invalid'),
                            'source' => ['pointer' => '/data/attributes/riceCapOtp'],
                        ]],
                    ], 422);
                }
                $tokenForReport = $this->challenges->lastToken($challengeId);
                self::$verifiedInRequest[$scene] = true;
                try {
                    $response = $handler->handle($request);
                } catch (\Throwable $e) {
                    if ($accountPayload !== null && $tokenForReport !== '') {
                        $this->verifier->report($tokenForReport, false, $accountPayload, null);
                    }
                    throw $e;
                } finally {
                    unset(self::$verifiedInRequest[$scene]);
                }
                if ($accountPayload !== null && $tokenForReport !== '') {
                    $status = $response->getStatusCode();
                    $this->verifier->report($tokenForReport, $status >= 200 && $status < 300, $accountPayload, null);
                }
                return $response;
            }
        }

        $token = $this->extractToken($request);
        $result = $token === ''
            ? ['ok' => false, 'verdict' => 'missing', 'event_id' => null]
            : $this->verifier->verify($token, $accountPayload);

        if (!$result['ok']) {
            $isRiskBlocked = in_array($result['verdict'], ['block', 'deny', 'challenge', 'step_up'], true);
            return new JsonResponse([
                'errors' => [[
                    'status' => '422',
                    'code' => $isRiskBlocked ? 'cap_account_blocked' : 'cap_failed',
                    'detail' => $this->translator->trans(
                        $isRiskBlocked ? 'cc2562-cap.forum.account_risk_blocked' : 'cc2562-cap.forum.verify_failed'
                    ),
                    'source' => ['pointer' => '/data/attributes/identification'],
                ]],
            ], 422);
        }

        // 若 capd 返回 challenge 且后台策略为「发送 6 位邮箱验证码二次确认」
        if ($scene === 'login'
            && $accountPayload !== null
            && in_array($result['verdict'], ['challenge', 'step_up'], true)
            && $this->verifier->challengeAction() === 'email_otp'
        ) {
            $body = $request->getParsedBody();
            $ident = is_array($body) ? (string) ($body['identification'] ?? '') : '';
            $password = is_array($body) ? (string) ($body['password'] ?? '') : '';
            $issued = $this->challenges->issueForLogin($ident, $password, $token, $result['stepup_code'] ?? null);
            if ($issued !== null) {
                return (new JsonResponse([
                    'errors' => [[
                        'status' => '422',
                        'code' => 'cap_challenge_required',
                        'detail' => $this->translator->trans('cc2562-cap.forum.otp_sent'),
                        'source' => ['pointer' => '/data/attributes/riceCapOtp'],
                        'meta' => ['challengeId' => $issued['challengeId']],
                    ]],
                ], 422))->withHeader('X-Cap-Challenge-Id', $issued['challengeId']);
            }
        }

        self::$verifiedInRequest[$scene] = true;
        try {
            $response = $handler->handle($request);
        } catch (\Throwable $e) {
            if ($accountPayload !== null) {
                $this->verifier->report($token, false, $accountPayload, $result['event_id']);
            }
            throw $e;
        } finally {
            unset(self::$verifiedInRequest[$scene]);
        }

        if ($accountPayload !== null) {
            $status = $response->getStatusCode();
            $this->verifier->report($token, $status >= 200 && $status < 300, $accountPayload, $result['event_id']);
        }

        return $response;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildAccountPayload(ServerRequestInterface $request, string $scene): ?array
    {
        if (!in_array($scene, ['login', 'register'], true) || !$this->enabled('enable_account_protection')) {
            return null;
        }

        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return null;
        }

        $rawIdentifier = '';
        if ($scene === 'login') {
            $rawIdentifier = (string) ($body['identification'] ?? '');
        } else {
            $attrs = is_array($body['data']['attributes'] ?? null) ? $body['data']['attributes'] : $body;
            $rawIdentifier = (string) ($attrs['email'] ?? $attrs['username'] ?? '');
        }

        $rawIdentifier = trim($rawIdentifier);
        if ($rawIdentifier === '') {
            return null;
        }

        $hashIdentifier = (bool) $this->settings->get('cc2562-cap.hash_account_identifier', true);
        $identifier = $hashIdentifier
            ? hash('sha256', strtolower($rawIdentifier))
            : $rawIdentifier;

        return [
            'identifier' => $identifier,
            'event' => $scene === 'login' ? 'login' : 'signup',
            'method' => 'password',
        ];
    }

    private function detectScene(ServerRequestInterface $request): ?string
    {
        $method = strtoupper($request->getMethod());
        $path = trim(rawurldecode($request->getUri()->getPath()), '/');
        $apiPath = preg_replace('~^api/~i', '', $path) ?? $path;
        $lower = strtolower($apiPath);

        if ($method === 'POST' && ($lower === 'login' || $lower === 'token')) {
            return 'login';
        }

        if ($method === 'POST' && ($lower === 'register' || ($lower === 'users' && !RequestUtil::getActor($request)->exists))) {
            return 'register';
        }

        if ($method === 'POST' && ($lower === 'discussions' || $lower === 'posts')) {
            return 'post';
        }
        if ($method === 'PATCH' && preg_match('~^posts/\d+$~', $lower)) {
            $body = $request->getParsedBody();
            $attrs = is_array($body) ? ($body['data']['attributes'] ?? null) : null;
            if (is_array($attrs) && array_key_exists('content', $attrs)) {
                return 'post';
            }
        }

        if ($method === 'GET' && ($lower === 'discussions' || $lower === 'posts')) {
            $query = $request->getQueryParams();
            $filter = $query['filter'] ?? null;
            if (is_array($filter) && isset($filter['q']) && is_string($filter['q']) && trim($filter['q']) !== '') {
                return 'search';
            }
        }

        return null;
    }

    private function extractToken(ServerRequestInterface $request): string
    {
        $header = trim($request->getHeaderLine('X-Cap-Token'));
        if ($header !== '') {
            return $header;
        }

        $body = $request->getParsedBody();
        if (is_array($body)) {
            foreach (['capToken', 'cap-token'] as $key) {
                if (isset($body[$key]) && is_string($body[$key]) && trim($body[$key]) !== '') {
                    return trim($body[$key]);
                }
            }
            $attrs = $body['data']['attributes'] ?? null;
            if (is_array($attrs)) {
                foreach (['capToken', 'cap-token'] as $key) {
                    if (isset($attrs[$key]) && is_string($attrs[$key]) && trim($attrs[$key]) !== '') {
                        return trim($attrs[$key]);
                    }
                }
            }
        }

        $query = $request->getQueryParams();
        if (isset($query['capToken']) && is_string($query['capToken'])) {
            return trim($query['capToken']);
        }

        return '';
    }

    private function enabled(string $key): bool
    {
        return (bool) $this->settings->get('cc2562-cap.' . $key, false);
    }
}
