<?php

declare(strict_types=1);

namespace Cc2562\Cap;

use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\UserRepository;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\Message;

final class ChallengeManager
{
    private const TTL_SECONDS = 600;
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private CacheRepository $cache,
        private Mailer $mailer,
        private UserRepository $users,
        private SettingsRepositoryInterface $settings,
        private TranslatorInterface $translator
    ) {
    }

    /** @var array<string, string> */
    private array $consumedTokens = [];

    /**
     * 仅在账号存在且密码正确时发送 6 位邮箱验证码，避免未授权邮箱轰炸或账号枚举。
     *
     * @return array{challengeId: string}|null
     */
    public function issueForLogin(string $identification, string $password, string $capToken = '', ?string $suggestedCode = null): ?array
    {
        $identification = trim($identification);
        if ($identification === '' || $password === '') {
            return null;
        }

        $user = $this->users->findByIdentification($identification);
        if (!$user || !$user->checkPassword($password)) {
            return null;
        }

        $email = trim((string) $user->email);
        if ($email === '' || str_ends_with(strtolower($email), '@persona.invalid')) {
            return null;
        }

        $code = ($suggestedCode !== null && preg_match('/^\d{6}$/D', $suggestedCode))
            ? $suggestedCode
            : str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $challengeId = bin2hex(random_bytes(16));
        $cacheKey = $this->cacheKey($challengeId);

        $this->cache->put($cacheKey, [
            'user_id' => (int) $user->id,
            'hash' => hash('sha256', $code),
            'attempts' => 0,
            'cap_token' => $capToken,
        ], self::TTL_SECONDS);

        $forumTitle = trim((string) $this->settings->get('forum_title', 'Forum'));
        $subject = $this->translator->trans('cc2562-cap.email.otp_subject', ['forumTitle' => $forumTitle]);
        $body = $this->translator->trans('cc2562-cap.email.otp_body', [
            'forumTitle' => $forumTitle,
            'code' => $code,
            'minutes' => (int) (self::TTL_SECONDS / 60),
        ]);

        try {
            $this->mailer->raw($body, function (Message $message) use ($email, $subject) {
                $message->to($email)->subject($subject);
            });
        } catch (\Throwable $e) {
            $this->cache->forget($cacheKey);
            try {
                resolve(\Psr\Log\LoggerInterface::class)->error('[cc2562-cap] Failed to send OTP email: ' . $e->getMessage());
            } catch (\Throwable) {
            }
            return null;
        }

        return ['challengeId' => $challengeId];
    }

    public function verifyOtp(string $challengeId, string $code, string $identification): bool
    {
        $challengeId = trim($challengeId);
        $code = trim($code);
        $identification = trim($identification);

        if (!preg_match('/^[a-f0-9]{32}$/D', $challengeId) || !preg_match('/^\d{6}$/D', $code) || $identification === '') {
            return false;
        }

        $cacheKey = $this->cacheKey($challengeId);
        $entry = $this->cache->get($cacheKey);
        if (!is_array($entry) || empty($entry['user_id']) || empty($entry['hash'])) {
            return false;
        }

        $attempts = (int) ($entry['attempts'] ?? 0);
        if ($attempts >= self::MAX_ATTEMPTS) {
            $this->cache->forget($cacheKey);
            return false;
        }

        $user = $this->users->findByIdentification($identification);
        if (!$user || (int) $user->id !== (int) $entry['user_id']) {
            return false;
        }

        if (!hash_equals((string) $entry['hash'], hash('sha256', $code))) {
            $attempts++;
            if ($attempts >= self::MAX_ATTEMPTS) {
                $this->cache->forget($cacheKey);
            } else {
                $entry['attempts'] = $attempts;
                $this->cache->put($cacheKey, $entry, self::TTL_SECONDS);
            }
            return false;
        }

        $this->consumedTokens[$challengeId] = (string) ($entry['cap_token'] ?? '');
        $this->cache->forget($cacheKey);
        return true;
    }

    public function lastToken(string $challengeId): string
    {
        return $this->consumedTokens[trim($challengeId)] ?? '';
    }

    private function cacheKey(string $challengeId): string
    {
        return 'cc2562-cap:otp:' . $challengeId;
    }
}
