<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Authentication;

use SiloKit\Contracts\Communications\Recipient;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Identity\AuthRef;
use SiloKit\Contracts\Json\CanonicalJson;
use SiloKit\Contracts\Time\Timestamp;

/**
 * Rules authentication.* (D52) as pure functions, matching contracts `conformance/reference/rules.py` and
 * `conformance/vectors/authentication.json`. Codes, grants and tokens pass through as
 * #[\SensitiveParameter]; nothing here logs or stores.
 */
final class AuthenticationRules
{
    public const PHONE_PROVIDER = 'silokit.phone';
    public const PURPOSE = '/^(sign_in|step_up|new_device|recovery|guardian_consent|[a-z][a-z0-9_]{0,31}:[a-z][a-z0-9_]{0,47})$/D';
    public const NAME = '/^[a-z][a-z0-9_]{0,31}$/D';
    public const SUBJECT = '/^aus_[0-9A-HJKMNP-TV-Z]{26}$/D';
    public const GRANT = '/^grt_[A-Za-z0-9_-]{43}$/D';
    public const REFRESH = '/^rft_[A-Za-z0-9_-]{43}$/D';
    private const ACTION = '/^[a-z][a-z0-9_]{0,31}(\.[a-z][a-z0-9_]{0,47}){1,3}$/D';
    public const KEY_USES = ['fingerprint', 'code', 'token', 'access', 'seal'];
    /** Actions reserved to module-auth's own flows, and the purpose each needs. */
    public const AUTH_ACTIONS = ['auth.sign_in' => ['sign_in'], 'auth.recovery_email.set' => ['recovery', 'step_up'],
        'auth.recovery_email.remove' => ['step_up'], 'auth.recovery.email' => ['recovery'], 'auth.recovery.complete' => ['recovery'],
        'auth.passkey.register' => ['step_up'], 'auth.passkey.revoke' => ['step_up']];
    /** D65: EdDSA (Ed25519), ES256 (P-256), RS256 (RSA ≥ 2048 bits), in the order offered to authenticators. */
    public const PASSKEY_ALGORITHMS = [-8, -7, -257];
    public const PASSKEY_TIMEOUT_SECONDS = 300;
    public const PASSKEY_GRANT_SECONDS = 120;
    public const PASSKEY_FIRST_SIGN_IN_SECONDS = 600;
    public const PASSKEY_GRANT = '/^pkg_[A-Za-z0-9_-]{43}$/D';
    public const PASSKEY_ENROLLMENT = '/^pke_[A-Za-z0-9_-]{43}$/D';
    public const PASSKEY_ID = '/^pky_[0-9A-HJKMNP-TV-Z]{26}$/D';
    public const PASSKEY_CHALLENGE_ID = '/^pkc_[0-9A-HJKMNP-TV-Z]{26}$/D';
    public const SESSION_ASSURANCE = ['code' => 'single_factor', 'channel_assertion' => 'single_factor', 'code_and_passkey' => 'phishing_resistant'];
    private const ASSURANCE_RANK = ['delegated' => 0, 'single_factor' => 1, 'phishing_resistant' => 2]; // D73 AG6: an agent never meets a step-up
    public const LIMIT_WINDOWS = ['per_target_hour' => 3600, 'per_target_day' => 86400, 'per_ip_minute' => 60,
        'per_scope_minute' => 60, 'global_minute' => 60, 'phone_match_per_asker_hour' => 3600, 'phone_match_per_phone_hour' => 3600,
        'phone_match_per_silo_hour' => 3600];
    /** D66: the phone match limits, checked in this order; `asker` counts only when the request names one. */
    public const PHONE_MATCH_LIMITS = ['phone_match_per_asker_hour' => 'asker', 'phone_match_per_phone_hour' => 'phone', 'phone_match_per_silo_hour' => 'silo'];
    public const PHONE_MATCH_MAX_CANDIDATES = 1000;
    public const PHONE_MATCH_RETENTION_SECONDS = 172800;
    public const PHONE_MATCH_SIGNAL = 'auth.phone_match_burst';
    private const PHONE_E164 = '/^\+[1-9][0-9]{6,14}$/D';
    private const PERSON_ID = '/^per_[0-9A-HJKMNP-TV-Z]{26}$/D';
    private const APPLICATION_PURPOSE = '/^[a-z][a-z0-9_]{0,31}:[a-z][a-z0-9_]{0,47}$/D';
    public const CODE_POLICY_BOUNDS = ['code_length' => [4, 10], 'code_ttl_seconds' => [60, 600], 'max_attempts' => [1, 5],
        'failed_block_seconds' => [60, 86400], 'lock_after_failed_challenges' => [1, 20], 'lock_window_seconds' => [60, 86400],
        'lock_seconds' => [60, 86400], 'grant_ttl_seconds' => [30, 600], 'access_ttl_seconds' => [60, 900],
        'suspicious_lock_seconds' => [60, 86400], 'retired_phone_block_seconds' => [86400, 31536000],
        'recovery_deadline_seconds' => [3600, 604800]];

    /** module-auth's Hub keys, one per use: HKDF-SHA256 of the master key, empty salt, 32 raw bytes. */
    public static function key(#[\SensitiveParameter] string $master, string $use): string
    {
        if (!\in_array($use, self::KEY_USES, true)) {
            throw ContractViolation::validation("Unknown key use {$use}.");
        }

        return hash_hkdf('sha256', $master, 32, "silokit.auth.{$use}.v1", '');
    }

    /** `hmac-sha256:` of `<kind>:<value>`; phones and emails normalised as module-communications does. */
    public static function fingerprint(#[\SensitiveParameter] string $key, string $kind, #[\SensitiveParameter] string $value): string
    {
        $value = match ($kind) {
            'phone' => Recipient::of('sms', $value)->value(),
            'email' => Recipient::of('email', $value)->value(),
            'device' => \strlen($value) >= 8 && \strlen($value) <= 256 ? $value
                : throw ContractViolation::validation('A device identifier is 8–256 bytes.'),
            default => throw ContractViolation::validation("Unknown fingerprint kind {$kind}."),
        };

        return self::tag($key, "{$kind}:{$value}");
    }

    public static function codeHash(#[\SensitiveParameter] string $key, string $challengeId, #[\SensitiveParameter] string $code): string
    {
        return self::tag($key, "{$challengeId}:{$code}");
    }

    public static function tokenHash(#[\SensitiveParameter] string $key, #[\SensitiveParameter] string $token): string
    {
        return self::tag($key, $token);
    }

    /**
     * A uniform code from CSPRNG bytes by rejection sampling over big-endian words (32-bit; 64-bit for 10
     * digits). Null when every word was rejected: draw more bytes.
     */
    public static function codeFromBytes(#[\SensitiveParameter] string $random, int $length): ?string
    {
        if ($length < 4 || $length > 10) {
            throw ContractViolation::validation('A code has 4–10 digits.');
        }
        $modulus = 10 ** $length;
        $size = $length > 9 ? 8 : 4;
        // Words are unsigned, and a 64-bit one does not fit a PHP int: divide exactly in base 2^16 instead.
        $limit = self::divide($size === 4 ? [1, 0, 0] : [1, 0, 0, 0, 0], $modulus)[0]; // floor(2^(8*size) / modulus)
        for ($i = 0; $i + $size <= \strlen($random); $i += $size) {
            [$q, $r] = self::divide(array_values(unpack('n*', substr($random, $i, $size))), $modulus);
            if ($q < $limit) { // the word is below the largest whole multiple of the modulus
                return str_pad((string) $r, $length, '0', STR_PAD_LEFT);
            }
        }

        return null;
    }

    /** @param array<string, mixed> $binding contracts authentication/binding */
    public static function checkBinding(string $purpose, array $binding): void
    {
        if (preg_match(self::PURPOSE, $purpose) !== 1) {
            throw ContractViolation::validation('Unknown challenge purpose.');
        }
        $action = $binding['action'] ?? null;
        if (!\is_string($action) || preg_match(self::ACTION, $action) !== 1) {
            throw ContractViolation::validation('A binding names its action.');
        }
        if (str_starts_with($action, 'auth.') && !\in_array($purpose, self::AUTH_ACTIONS[$action] ?? [], true)) {
            throw ContractViolation::validation('Actions auth.* are reserved to module-auth with their own purpose.');
        }
        if ($purpose === 'sign_in' && ($action !== 'auth.sign_in' || !isset($binding['channel'], $binding['audience']))) {
            throw ContractViolation::validation('A sign-in binding is auth.sign_in with its channel and audience.');
        }
        if (str_starts_with($action, 'auth.recovery.') && !isset($binding['resource_ref'])) {
            throw ContractViolation::validation('A recovery step names its recovery.');
        }
        if (str_starts_with($action, 'auth.passkey.') && (!isset($binding['session_id']) || ($action === 'auth.passkey.revoke') !== isset($binding['resource_ref']))) {
            throw ContractViolation::validation('A passkey change names its session; a revocation, its passkey.');
        }
    }

    /** @param array<string, mixed> $binding */
    public static function bindingDigest(string $purpose, array $binding): string
    {
        self::checkBinding($purpose, $binding);

        return CanonicalJson::digest(['purpose' => $purpose, 'binding' => $binding]);
    }

    /** Which target and delivery each purpose takes (rule authentication.challenge-targets). */
    public static function checkTarget(string $purpose, string $target, string $delivery, ?string $recoveryStatus = null): void
    {
        $ok = match (true) {
            $purpose === 'sign_in' => $target === 'phone' && $delivery === 'sms',
            \in_array($purpose, ['step_up', 'new_device'], true) => $target === 'session_id' && $delivery === 'sms',
            $purpose === 'guardian_consent' => $target === 'person_id' && $delivery === 'sms',
            $purpose === 'recovery' && $target === 'recovery_id' => $delivery === (['awaiting_email' => 'email', 'ready' => 'sms'][$recoveryStatus]
                ?? throw new SiloKitException(ErrorCode::InvalidTransition, 'This recovery takes no code now.')),
            $purpose === 'recovery' => $target === 'email' && $delivery === 'email',
            default => \in_array($target, ['session_id', 'person_id'], true) && $delivery === 'sms',
        };
        if (!$ok) {
            throw ContractViolation::validation("A {$purpose} challenge does not go to a {$target} by {$delivery}.");
        }
    }

    /**
     * @param array{status: string, attempts_left: int, expires_at: string} $challenge
     * @return array{status: string, attempts_left: int}
     */
    public static function afterAttempt(array $challenge, bool $correct, Timestamp $now): array
    {
        if ($challenge['status'] !== 'issued') {
            throw new SiloKitException(ErrorCode::InvalidTransition, 'This challenge is over.');
        }
        $left = $challenge['attempts_left'];
        if ($now->value >= Timestamp::parse($challenge['expires_at'])->value) {
            return ['status' => 'expired', 'attempts_left' => $left];
        }
        if ($correct) {
            return ['status' => 'verified', 'attempts_left' => $left];
        }

        return ['status' => --$left === 0 ? 'failed' : 'issued', 'attempts_left' => $left];
    }

    /**
     * @param list<string> $failures when each failed challenge for one target ended
     * @param array<string, mixed> $policy contracts authentication/code-policy
     * @return array{state: 'open'|'blocked'|'locked', until: ?string}
     */
    public static function targetState(array $failures, Timestamp $now, array $policy): array
    {
        $t = $now->value->getTimestamp();
        $times = array_map(static fn (string $f): int => Timestamp::parse($f)->value->getTimestamp(), $failures);
        sort($times);
        $recent = array_values(array_filter($times, static fn (int $f): bool => $t - $f < $policy['lock_window_seconds']));
        if (\count($recent) >= $policy['lock_after_failed_challenges']) {
            $until = end($recent) + $policy['lock_seconds'];
            if ($until > $t) {
                return ['state' => 'locked', 'until' => self::iso($until)];
            }
        }
        if ($times !== []) {
            $until = end($times) + $policy['failed_block_seconds'];
            if ($until > $t) {
                return ['state' => 'blocked', 'until' => self::iso($until)];
            }
        }

        return ['state' => 'open', 'until' => null];
    }

    /** @param list<string> $admittedAt */
    public static function windowAdmits(array $admittedAt, Timestamp $now, int $windowSeconds, int $limit): bool
    {
        $t = $now->value->getTimestamp();
        $n = 0;
        foreach ($admittedAt as $a) {
            $age = $t - Timestamp::parse($a)->value->getTimestamp();
            $n += (int) ($age >= 0 && $age < $windowSeconds);
        }

        return $n < $limit;
    }

    /** @param array<string, mixed> $policy */
    public static function checkCodePolicy(array $policy): void
    {
        $expected = [...array_keys(self::CODE_POLICY_BOUNDS), 'new_device_mode'];
        if (array_diff($expected, array_keys($policy)) !== [] || array_diff(array_keys($policy), $expected) !== []) {
            throw ContractViolation::validation('A code policy names every value and no other.');
        }
        foreach (self::CODE_POLICY_BOUNDS as $name => [$lo, $hi]) {
            if (!\is_int($policy[$name]) || $policy[$name] < $lo || $policy[$name] > $hi) {
                throw ContractViolation::validation("auth.{$name} is an integer from {$lo} to {$hi}.");
            }
        }
        if (!\in_array($policy['new_device_mode'], ['notify', 'hold'], true)) {
            throw ContractViolation::validation('auth.new_device_mode is notify or hold.');
        }
    }

    /**
     * Every refusal is UNAUTHENTICATED, alike, so a caller learns nothing about why.
     *
     * @param array{purpose: string, binding_digest: string, expires_at: string, consumed: bool} $grant the stored record
     * @param array<string, mixed> $binding
     */
    public static function checkGrant(array $grant, string $purpose, array $binding, Timestamp $now): void
    {
        $digest = null;
        try {
            $digest = self::bindingDigest($purpose, $binding);
        } catch (ContractViolation) {
        }
        if ($grant['consumed'] || $now->value >= Timestamp::parse($grant['expires_at'])->value || $grant['purpose'] !== $purpose
            || $digest === null || !hash_equals($grant['binding_digest'], $digest)) {
            throw new SiloKitException(ErrorCode::Unauthenticated, 'This grant does not authorise this action.');
        }
    }

    /** @param array<string, mixed> $claims contracts authentication/access-claims */
    public static function accessToken(#[\SensitiveParameter] string $key, string $kid, array $claims): string
    {
        $head = self::b64(CanonicalJson::encode(['alg' => 'HS256', 'kid' => $kid, 'typ' => 'JWT']));
        $body = self::b64(CanonicalJson::encode($claims));

        return "{$head}.{$body}." . self::b64(hash_hmac('sha256', "{$head}.{$body}", $key, true));
    }

    /**
     * @return array<string, mixed> the claims
     * @throws SiloKitException UNAUTHENTICATED
     */
    public static function verifyAccess(#[\SensitiveParameter] string $key, #[\SensitiveParameter] string $token, string $audience, int $now): array
    {
        $refuse = static fn (): SiloKitException => new SiloKitException(ErrorCode::Unauthenticated, 'The access token is not valid here.');
        $parts = explode('.', $token);
        if (\count($parts) !== 3) {
            throw $refuse();
        }
        [$head, $body, $sig] = $parts;
        $given = self::unb64($sig);
        if ($given === null || !hash_equals(hash_hmac('sha256', "{$head}.{$body}", $key, true), $given)) {
            throw $refuse();
        }
        try {
            $header = json_decode((string) self::unb64($head), true, 8, JSON_THROW_ON_ERROR);
            $claims = json_decode((string) self::unb64($body), true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw $refuse();
        }
        if (!\is_array($header) || !\is_array($claims) || ($header['alg'] ?? null) !== 'HS256' || ($claims['iss'] ?? null) !== 'silokit'
            || ($claims['aud'] ?? null) !== $audience || !\is_int($claims['exp'] ?? null) || $now >= $claims['exp']
            || ($claims['sst'] ?? null) !== 'active') {
            throw $refuse();
        }

        return $claims;
    }

    /** 'rotate' or 'reuse' (revoke the family). */
    public static function refreshOutcome(string $sessionStatus, int $current, int $presented, Timestamp $now, Timestamp $expiresAt): string
    {
        if (!\in_array($sessionStatus, ['active', 'pending_confirmation'], true) || $now->value >= $expiresAt->value || $presented > $current) {
            throw new SiloKitException(ErrorCode::Unauthenticated, 'This refresh token is not valid.');
        }

        return $presented === $current ? 'rotate' : 'reuse';
    }

    /** @param list<string> $recentCountries */
    public static function suspicious(?string $deviceStatus, ?string $ipCountry, array $recentCountries): bool
    {
        return $deviceStatus !== 'trusted' && $ipCountry !== null && $ipCountry !== '' && $recentCountries !== []
            && !\in_array($ipCountry, $recentCountries, true);
    }

    /** @return array{outcome: 'blocked'}|array{outcome: 'started', status: string, device_status: string, alert: bool} */
    public static function sessionStart(string $mode, ?string $deviceStatus, bool $hasOtherTrustedDevice, bool $suspicious): array
    {
        if ($deviceStatus === 'disowned' || $suspicious) {
            return ['outcome' => 'blocked'];
        }
        if ($deviceStatus === 'trusted' || !$hasOtherTrustedDevice) {
            return ['outcome' => 'started', 'status' => 'active', 'device_status' => 'trusted', 'alert' => false];
        }

        return ['outcome' => 'started', 'status' => $mode === 'notify' ? 'active' : 'pending_confirmation', 'device_status' => 'pending', 'alert' => true];
    }

    /**
     * @param array{session_id: string, person_id: string, status: string, device_status: string} $answering
     * @param array{session_id: string, person_id: string, status: string, device_status: string} $target
     */
    public static function checkAnswer(array $answering, array $target): void
    {
        if ($answering['session_id'] === $target['session_id'] || $answering['person_id'] !== $target['person_id']
            || $answering['status'] !== 'active' || $answering['device_status'] !== 'trusted'
            || !\in_array($target['status'], ['active', 'pending_confirmation'], true) || $target['device_status'] !== 'pending') {
            throw new SiloKitException(ErrorCode::PolicyDenied, 'Only another trusted session of the same person can answer.');
        }
    }

    /**
     * Rule authentication.recovery-email-change (D54): whether setting or removing a recovery email may go
     * ahead. $stepUp is null when no step_up grant came, else whether it was valid for this action and
     * session. The grant is judged before whether an email exists.
     *
     * @return array{step_up_required: bool, notice_to_old: bool}
     * @throws SiloKitException UNAUTHENTICATED, RESOURCE_NOT_FOUND
     */
    public static function recoveryEmailChange(string $operation, bool $hasEmail, ?bool $stepUp): array
    {
        if ($operation !== 'set' && $operation !== 'remove') {
            throw ContractViolation::validation('A recovery email is set or removed.');
        }
        if ($operation === 'set' && !$hasEmail) {
            return ['step_up_required' => false, 'notice_to_old' => false];
        }
        if ($stepUp !== true) {
            throw new SiloKitException(ErrorCode::Unauthenticated, 'A code to the phone is needed first.');
        }
        if (!$hasEmail) {
            throw new SiloKitException(ErrorCode::ResourceNotFound, 'No recovery email is set.');
        }

        return ['step_up_required' => true, 'notice_to_old' => true];
    }

    /** @param array{status: string, requested_by: string, deadline: string} $recovery */
    public static function checkDecision(array $recovery, string $decidedBy, Timestamp $now): void
    {
        if ($recovery['status'] !== 'awaiting_approval') {
            throw new SiloKitException(ErrorCode::InvalidTransition, 'This recovery is not awaiting approval.');
        }
        if ($decidedBy === $recovery['requested_by']) {
            throw new SiloKitException(ErrorCode::PolicyDenied, 'The attester cannot decide their own recovery.');
        }
        if ($now->value >= Timestamp::parse($recovery['deadline'])->value) {
            throw new SiloKitException(ErrorCode::InvalidTransition, 'The recovery passed its deadline.');
        }
    }

    public static function phoneAuthRef(string $subject): AuthRef
    {
        if (preg_match(self::SUBJECT, $subject) !== 1) {
            throw ContractViolation::validation('A phone subject is aus_<ULID>, never a phone number.');
        }

        return AuthRef::of(self::PHONE_PROVIDER, $subject);
    }

    private static function tag(string $key, string $message): string
    {
        return 'hmac-sha256:' . hash_hmac('sha256', $message, $key);
    }

    private static function iso(int $unix): string
    {
        return Timestamp::fromDateTime(new \DateTimeImmutable("@{$unix}"))->toString();
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function unb64(string $text): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]*$/D', $text) !== 1) {
            return null;
        }
        $out = base64_decode(strtr($text, '-_', '+/') . str_repeat('=', (4 - \strlen($text) % 4) % 4), true);

        return $out === false ? null : $out;
    }

    /**
     * Long division of a big-endian base-2^16 number by $m (< 2^35): [quotient, remainder]. Every
     * intermediate stays below 2^51.
     *
     * @param list<int> $digits
     * @return array{int, int}
     */
    private static function divide(array $digits, int $m): array
    {
        $q = 0;
        $r = 0;
        foreach ($digits as $d) {
            $cur = $r * 65536 + $d;
            $q = $q * 65536 + intdiv($cur, $m);
            $r = $cur % $m;
        }

        return [$q, $r];
    }

    // ---- passkeys (D65) ----

    /** Rule authentication.passkey-assertion: a counter not higher than the stored one, both not 0, may be a clone. */
    public static function passkeyCounter(int $stored, int $received): string
    {
        if ($stored === 0 && $received === 0) {
            return 'ok';
        }

        return $received > $stored ? 'ok' : 'clone_suspected';
    }

    /**
     * Rule authentication.passkey-enrollment: who may add a passkey. The first (none active) needs a valid enrollment
     * grant and a phone sign-in at most 600 seconds old; another, a valid passkey grant. A phone code alone never.
     *
     * @param ?string $enrollment 'valid', 'invalid' or null
     * @param ?string $passkeyGrant 'valid', 'invalid' or null
     * @return string 'enrollment' or 'assertion': what allowed it
     * @throws SiloKitException UNAUTHENTICATED
     */
    public static function passkeyAddition(int $activePasskeys, ?string $enrollment, ?int $signedInSecondsAgo, ?string $passkeyGrant): string
    {
        $refused = new SiloKitException(ErrorCode::Unauthenticated, 'Adding a passkey needs an enrollment grant or one of your passkeys.');
        if ($activePasskeys === 0) {
            if ($enrollment !== 'valid' || $signedInSecondsAgo === null || $signedInSecondsAgo < 0 || $signedInSecondsAgo > self::PASSKEY_FIRST_SIGN_IN_SECONDS) {
                throw $refused;
            }

            return 'enrollment';
        }
        if ($passkeyGrant !== 'valid') {
            throw $refused;
        }

        return 'assertion';
    }

    public static function sessionAssurance(string $method): string
    {
        return self::SESSION_ASSURANCE[$method] ?? throw ContractViolation::validation('Unknown session method.');
    }

    /** Rule authentication.session-assurance. @throws SiloKitException ASSURANCE_REQUIRED */
    public static function assuranceAdmits(?string $required, string $actual): void
    {
        if ($required === null) {
            return;
        }
        if (!isset(self::ASSURANCE_RANK[$required], self::ASSURANCE_RANK[$actual])) {
            throw ContractViolation::validation('Unknown assurance.');
        }
        if (self::ASSURANCE_RANK[$actual] < self::ASSURANCE_RANK[$required]) {
            throw new SiloKitException(ErrorCode::AssuranceRequired, "This sign-in needs {$required} assurance.");
        }
    }

    /**
     * Rule authentication.passkey-config, at boot.
     *
     * @param array<string, mixed> $config contracts authentication/passkey-config
     * @return array{rp_id: string, rp_name: string, origins: list<string>, enrollment_ttl: int}
     */
    public static function checkPasskeyConfig(array $config, bool $testMode = false): array
    {
        $bad = static fn (string $why): ContractViolation => ContractViolation::validation("auth.passkeys: {$why}");
        if (array_diff(array_keys($config), ['rp_id', 'rp_name', 'origins', 'enrollment_ttl']) !== []) {
            throw $bad('unknown fields.');
        }
        $rpId = $config['rp_id'] ?? null;
        $host = '/^(?=.{1,253}$)[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/D';
        if (!\is_string($rpId) || preg_match($host, $rpId) !== 1 || preg_match('/^[0-9.]+$/D', $rpId) === 1 || ($rpId === 'localhost' && !$testMode)) {
            throw $bad('rp_id is a host name.');
        }
        $name = $config['rp_name'] ?? null;
        if (!\is_string($name) || mb_strlen($name) < 1 || mb_strlen($name) > 64) {
            throw $bad('rp_name is 1–64 characters.');
        }
        $ttl = $config['enrollment_ttl'] ?? 86400;
        if (!\is_int($ttl) || $ttl < 3600 || $ttl > 604800) {
            throw $bad('enrollment_ttl is 3600–604800 seconds.');
        }
        $origins = $config['origins'] ?? null;
        if (!\is_array($origins) || !array_is_list($origins) || \count($origins) < 1 || \count($origins) > 10 || \count(array_unique($origins)) !== \count($origins)) {
            throw $bad('1–10 distinct origins.');
        }
        foreach ($origins as $origin) {
            if (!\is_string($origin) || preg_match('#^(https|http)://([a-z0-9.-]+)(:[0-9]{1,5})?$#D', $origin, $m) !== 1) {
                throw $bad('an origin is scheme://host[:port].');
            }
            if ($m[1] === 'http' && !($testMode && $m[2] === 'localhost')) {
                throw $bad('origins are https (http://localhost in test mode only).');
            }
            if ($m[2] !== $rpId && !str_ends_with($m[2], '.' . $rpId)) {
                throw $bad('every origin is rp_id or under it.');
            }
        }

        return ['rp_id' => $rpId, 'rp_name' => $name, 'origins' => $origins, 'enrollment_ttl' => $ttl];
    }

    /**
     * Rule authentication.phone-match, the request (D66): an E.164 phone, 1–1,000 distinct candidate PERSON ids, an
     * application purpose `<application>:<name>`, and optionally the asking PERSON.
     *
     * @param array<string, mixed> $request contracts authentication/phone-match-request
     * @return array{phone: string, candidates: list<string>, purpose: string, asker_person_id: ?string}
     * @throws ContractViolation VALIDATION_FAILED
     */
    public static function checkPhoneMatch(array $request): array
    {
        $bad = static fn (): ContractViolation => ContractViolation::validation('A phone match is an E.164 phone, 1–1,000 distinct PERSON ids, an application purpose and maybe the asker.');
        if (array_diff(array_keys($request), ['phone', 'candidates', 'purpose', 'asker_person_id']) !== []
            || !isset($request['phone'], $request['candidates'], $request['purpose'])) {
            throw $bad();
        }
        [$phone, $candidates, $purpose] = [$request['phone'], $request['candidates'], $request['purpose']];
        if (!\is_string($phone) || preg_match(self::PHONE_E164, $phone) !== 1 || !\is_string($purpose) || preg_match(self::APPLICATION_PURPOSE, $purpose) !== 1) {
            throw $bad();
        }
        if (!\is_array($candidates) || !array_is_list($candidates) || \count($candidates) < 1 || \count($candidates) > self::PHONE_MATCH_MAX_CANDIDATES) {
            throw $bad();
        }
        foreach ($candidates as $c) {
            if (!\is_string($c) || preg_match(self::PERSON_ID, $c) !== 1) {
                throw $bad();
            }
        }
        if (\count(array_unique($candidates)) !== \count($candidates)) {
            throw $bad();
        }
        $asker = $request['asker_person_id'] ?? null;
        if ($asker !== null && (!\is_string($asker) || preg_match(self::PERSON_ID, $asker) !== 1)) {
            throw $bad();
        }

        return ['phone' => $phone, 'candidates' => $candidates, 'purpose' => $purpose, 'asker_person_id' => $asker];
    }

    /**
     * Rule authentication.phone-match, the limits: the first limit already reached by the matches admitted in the last
     * hour, or null. Any is RATE_LIMITED; `phone_match_per_silo_hour` also signals PHONE_MATCH_SIGNAL.
     *
     * @param array{asker: int, phone: int, silo: int} $counts
     * @param array<string, int> $limits
     */
    public static function phoneMatchLimit(array $counts, array $limits, bool $hasAsker): ?string
    {
        foreach (self::PHONE_MATCH_LIMITS as $name => $key) {
            if ($key === 'asker' && !$hasAsker) {
                continue;
            }
            if ($counts[$key] >= $limits[$name]) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Rule authentication.phone-match, the answer: the candidate whose active binding is the phone and who holds a
     * PERSONA in the caller's Silo, else null; anyone else's, pending, retired or unknown phones alike.
     *
     * @param list<string> $candidates
     * @param list<array{person_id: string, phone: string, status: string}> $bindings
     * @param list<string> $personas
     */
    public static function phoneMatch(string $phone, array $candidates, array $bindings, array $personas): ?string
    {
        foreach ($bindings as $b) {
            if ($b['status'] === 'active' && $b['phone'] === $phone && \in_array($b['person_id'], $candidates, true) && \in_array($b['person_id'], $personas, true)) {
                return $b['person_id'];
            }
        }

        return null;
    }
}
