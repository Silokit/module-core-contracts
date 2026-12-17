<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Conformance;

use SiloKit\Contracts\Authentication\AuthenticationRules as A;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Time\Timestamp;

/** AuthenticationRules against contracts `conformance/vectors/authentication.json` (rules authentication.*, D52). */
final class AuthenticationVectorsTest extends ContractsTestCase
{
    /** @var array<string, mixed> */
    private static array $v;

    public static function setUpBeforeClass(): void
    {
        self::$v = self::json('conformance/vectors/authentication.json');
    }

    private static function key(string $use): string
    {
        return A::key(hex2bin(self::$v['master_key']), $use);
    }

    /** The error code a call throws, or null. */
    private static function error(callable $run): ?string
    {
        try {
            $run();
        } catch (ContractViolation $e) {
            return $e->errorCode->value;
        } catch (SiloKitException $e) {
            return $e->errorCode->value;
        }

        return null;
    }

    private static function ts(string $t): Timestamp
    {
        return Timestamp::parse($t);
    }

    public function testKeysFingerprintsAndHashes(): void
    {
        foreach (self::$v['keys'] as $c) {
            $e = self::error(fn () => A::key(hex2bin(self::$v['master_key']), $c['use']));
            self::assertSame($c['error'] ?? null, $e, $c['name']);
            if (!isset($c['error'])) {
                self::assertSame($c['key'], bin2hex(self::key($c['use'])), $c['name']);
            }
        }
        foreach (self::$v['fingerprints'] as $c) {
            $e = self::error(fn () => A::fingerprint(self::key('fingerprint'), $c['kind'], $c['value']));
            self::assertSame($c['error'] ?? null, $e, $c['name']);
            if (!isset($c['error'])) {
                self::assertSame($c['fingerprint'], A::fingerprint(self::key('fingerprint'), $c['kind'], $c['value']), $c['name']);
            }
        }
        foreach (self::$v['code_hashes'] as $c) {
            self::assertSame($c['hash'], A::codeHash(self::key('code'), $c['challenge_id'], $c['code']), $c['name']);
        }
        foreach (self::$v['token_hashes'] as $c) {
            self::assertSame($c['hash'], A::tokenHash(self::key('token'), $c['token']), $c['name']);
        }
    }

    public function testCodesAreDrawnWithoutBias(): void
    {
        foreach (self::$v['codes'] as $c) {
            $e = self::error(fn () => A::codeFromBytes(hex2bin($c['random']), $c['length']));
            self::assertSame($c['error'] ?? null, $e, $c['name']);
            if (!isset($c['error'])) {
                self::assertSame($c['code'], A::codeFromBytes(hex2bin($c['random']), $c['length']), $c['name']);
            }
        }
    }

    public function testBindingsTargetsAndGrants(): void
    {
        foreach (self::$v['bindings'] as $c) {
            $e = self::error(fn () => A::bindingDigest($c['purpose'], $c['binding']));
            self::assertSame($c['error'] ?? null, $e, $c['name']);
            if (!isset($c['error'])) {
                self::assertSame($c['digest'], A::bindingDigest($c['purpose'], $c['binding']), $c['name']);
            }
        }
        foreach (self::$v['targets'] as $c) {
            self::assertSame($c['error'] ?? null, self::error(fn () => A::checkTarget($c['purpose'], $c['target'], $c['delivery'], $c['recovery_status'])), $c['name']);
        }
        foreach (self::$v['grants'] as $c) {
            self::assertSame($c['error'] ?? null, self::error(fn () => A::checkGrant($c['grant'], $c['purpose'], $c['binding'], self::ts($c['now']))), $c['name']);
        }
    }

    public function testAttemptsBlocksLocksAndLimits(): void
    {
        foreach (self::$v['attempts'] as $c) {
            $e = self::error(fn () => A::afterAttempt($c['challenge'], $c['correct'], self::ts($c['now'])));
            self::assertSame($c['error'] ?? null, $e, $c['name']);
            if (!isset($c['error'])) {
                self::assertSame($c['result'], A::afterAttempt($c['challenge'], $c['correct'], self::ts($c['now'])), $c['name']);
            }
        }
        foreach (self::$v['target_states'] as $c) {
            self::assertSame($c['result'], A::targetState($c['failures'], self::ts($c['now']), self::$v['policy']), $c['name']);
        }
        foreach (self::$v['windows'] as $c) {
            self::assertSame($c['admits'], A::windowAdmits($c['admitted_at'], self::ts($c['now']), $c['window_seconds'], $c['limit']), $c['name']);
        }
        self::assertSame(self::$v['limit_windows'], A::LIMIT_WINDOWS);
        foreach (self::$v['code_policies'] as $c) {
            self::assertSame($c['error'] ?? null, self::error(fn () => A::checkCodePolicy($c['policy'])), $c['name']);
        }
    }

    public function testAccessTokensAndRefreshes(): void
    {
        $t = self::$v['access_tokens'];
        self::assertSame($t['token'], A::accessToken(self::key('access'), $t['kid'], $t['claims']));
        foreach ($t['verifications'] as $c) {
            $e = self::error(fn () => A::verifyAccess(self::key('access'), $c['token'], $c['audience'], $c['now']));
            self::assertSame($c['valid'] ? null : 'UNAUTHENTICATED', $e, $c['name']);
        }
        foreach (self::$v['refreshes'] as $c) {
            $run = fn () => A::refreshOutcome($c['session_status'], $c['current_generation'], $c['presented_generation'], self::ts($c['now']), self::ts($c['expires_at']));
            self::assertSame($c['error'] ?? null, self::error($run), $c['name']);
            if (!isset($c['error'])) {
                self::assertSame($c['outcome'], $run(), $c['name']);
            }
        }
    }

    public function testDevicesAnswersRecoveriesAndSubjects(): void
    {
        foreach (self::$v['session_starts'] as $c) {
            self::assertSame($c['result'], A::sessionStart($c['mode'], $c['device_status'], $c['has_other_trusted_device'], $c['suspicious']), $c['name']);
        }
        foreach (self::$v['suspicious'] as $c) {
            self::assertSame($c['suspicious'], A::suspicious($c['device_status'], $c['ip_country'], $c['recent_countries']), $c['name']);
        }
        foreach (self::$v['answers'] as $c) {
            self::assertSame($c['error'] ?? null, self::error(fn () => A::checkAnswer($c['answering'], $c['target'])), $c['name']);
        }
        foreach (self::$v['recovery_decisions'] as $c) {
            self::assertSame($c['error'] ?? null, self::error(fn () => A::checkDecision($c['recovery'], $c['decided_by'], self::ts($c['now']))), $c['name']);
        }
        foreach (self::$v['recovery_email_changes'] as $c) {
            $stepUp = $c['step_up'] === null ? null : $c['step_up'] === 'valid';
            $run = fn () => A::recoveryEmailChange($c['operation'], $c['has_email'], $stepUp);
            self::assertSame($c['error'] ?? null, self::error($run), $c['name']);
            if (!isset($c['error'])) {
                self::assertSame($c['result'], $run(), $c['name']);
            }
        }
        foreach (self::$v['auth_refs'] as $c) {
            $e = self::error(fn () => A::phoneAuthRef($c['subject']));
            self::assertSame($c['error'] ?? null, $e, $c['name']);
            if (!isset($c['error'])) {
                self::assertSame($c['auth_ref'], A::phoneAuthRef($c['subject'])->toContract(), $c['name']);
            }
        }
    }

    /** D65: the dependency-free passkey rules; the ceremonies themselves are checked in module-auth. */
    public function testPasskeyCountersAdditionsAssuranceAndConfig(): void
    {
        $p = self::$v['passkeys'];
        foreach ($p['counters'] as $c) {
            self::assertSame($c['outcome'], A::passkeyCounter($c['stored'], $c['received']), $c['name']);
        }
        foreach ($p['additions'] as $c) {
            $out = null;
            $e = self::error(function () use ($c, &$out): void {
                $out = A::passkeyAddition($c['active_passkeys'], $c['enrollment'], $c['signed_in_seconds_ago'], $c['passkey_grant']);
            });
            self::assertSame($c['error'] ?? null, $e, $c['name']);
            self::assertSame($c['result'] ?? null, $out, $c['name']);
        }
        foreach ($p['assurance'] as $c) {
            self::assertSame($c['error'] ?? null, self::error(fn () => A::assuranceAdmits($c['required'], A::sessionAssurance($c['method']))), $c['name']);
        }
        foreach ($p['configs'] as $c) {
            $out = null;
            $e = self::error(function () use ($c, &$out): void {
                $out = A::checkPasskeyConfig($c['config'], $c['test_mode']);
            });
            self::assertSame($c['error'] ?? null, $e, $c['name']);
            self::assertSame($c['result'] ?? null, $out, $c['name']);
        }
    }

    /** D66: the phone match request, limits and answer. */
    public function testPhoneMatchRequestsLimitsAndAnswers(): void
    {
        $p = self::$v['phone_matches'];
        foreach ($p['requests'] as $c) {
            self::assertSame($c['valid'] ? null : 'VALIDATION_FAILED', self::error(fn () => A::checkPhoneMatch($c['request'])), $c['name']);
        }
        foreach ($p['limits'] as $c) {
            self::assertSame($c['result'], A::phoneMatchLimit($c['counts'], $p['defaults'], $c['has_asker']), $c['name']);
        }
        foreach ($p['answers'] as $c) {
            self::assertSame($c['result'], A::phoneMatch($c['phone'], $c['candidates'], $p['bindings'], $p['personas']), $c['name']);
        }
        self::assertSame([A::PHONE_MATCH_MAX_CANDIDATES, A::PHONE_MATCH_RETENTION_SECONDS, A::PHONE_MATCH_SIGNAL],
            [$p['max_candidates'], $p['retention_seconds'], $p['signal']]);
        self::assertSame(array_keys($p['defaults']), array_keys(A::PHONE_MATCH_LIMITS));
    }
}
