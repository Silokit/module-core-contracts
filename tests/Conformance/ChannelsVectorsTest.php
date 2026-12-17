<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Conformance;

use SiloKit\Contracts\Channels\ChannelRules;
use SiloKit\Contracts\Communications\Recipient;
use SiloKit\Contracts\Communications\WhatsAppRules;
use SiloKit\Contracts\Error\SiloKitException;

/** D60: ChannelRules and WhatsAppRules against contracts' vectors channels.json, case by case. */
final class ChannelsVectorsTest extends ContractsTestCase
{
    /** @return array<string, mixed> */
    private static function v(string $section): array
    {
        $cases = self::json('conformance/vectors/channels.json')[$section];
        self::assertNotEmpty($cases, $section);

        return $cases;
    }

    /** @param callable(): mixed $run @return array{mixed, string|null} */
    private static function attempt(callable $run): array
    {
        try {
            return [$run(), null];
        } catch (SiloKitException $e) {
            return [null, $e->errorCode->value];
        }
    }

    public function testSignatures(): void
    {
        foreach (self::v('meta_signatures') as $c) {
            self::assertSame($c['signature'], ChannelRules::metaSignature($c['app_secret'], $c['raw_body']), $c['name']);
        }
        foreach (self::v('twilio_signatures') as $c) {
            self::assertSame($c['signature'], ChannelRules::twilioSignature($c['auth_token'], $c['url'], $c['params']), $c['name']);
        }
        foreach (self::v('verifications') as $c) {
            [, $error] = self::attempt(static fn () => ChannelRules::verifySignature($c['provider'], $c['secret'], $c['header'],
                $c['raw_body'] ?? '', $c['url'] ?? '', $c['params'] ?? []));
            self::assertSame($c['error'] ?? null, $error, $c['name']);
        }
    }

    public function testHandshakes(): void
    {
        foreach (self::v('handshakes') as $c) {
            [$out, $error] = self::attempt(static fn () => ChannelRules::metaHandshake($c['verify_token'], $c['query']));
            isset($c['error']) ? self::assertSame($c['error'], $error, $c['name']) : self::assertSame($c['answer'], $out, $c['name']);
        }
    }

    public function testSenders(): void
    {
        foreach (self::v('senders') as $c) {
            [$out, $error] = self::attempt(static fn () => ChannelRules::normaliseSender($c['provider'], $c['raw']));
            isset($c['error']) ? self::assertSame($c['error'], $error, $c['name']) : self::assertSame($c['sender'], $out, $c['name']);
        }
    }

    public function testMetaPayloads(): void
    {
        foreach (self::v('meta_payloads') as $c) {
            [$out, $error] = self::attempt(static fn () => ChannelRules::normaliseMeta($c['payload'], $c['phone_number_id']));
            isset($c['error']) ? self::assertSame($c['error'], $error, $c['name']) : self::assertEquals($c['normalised'], $out, $c['name']);
        }
    }

    public function testTwilioPosts(): void
    {
        foreach (self::v('twilio_posts') as $c) {
            [$out, $error] = self::attempt(static fn () => ChannelRules::normaliseTwilio($c['params'], $c['number'], $c['received_at']));
            isset($c['error']) ? self::assertSame($c['error'], $error, $c['name']) : self::assertEquals($c['normalised'], $out, $c['name']);
        }
    }

    public function testFloodOrderRetriesAndAssertions(): void
    {
        foreach (self::v('flood') as $c) {
            self::assertSame($c['admits'], ChannelRules::floodAdmits($c['received_at'], $c['now'], $c['cap']), $c['name']);
        }
        foreach (self::v('sender_order') as $c) {
            self::assertSame($c['next'], ChannelRules::nextForSender($c['messages']), $c['name']);
        }
        foreach (self::v('handler_retries') as $c) {
            self::assertSame($c['delay_seconds'], ChannelRules::handlerRetryDelay($c['failures']), $c['name']);
        }
        foreach (self::v('assertions') as $c) {
            self::assertSame($c['allowed'], ChannelRules::assertionAllowed($c['mode'], $c['live_money_enabled']), $c['name']);
        }
    }

    public function testWhatsAppSends(): void
    {
        $templates = self::json('conformance/vectors/channels.json')['templates'];
        foreach (self::v('sends') as $c) {
            [, $error] = self::attempt(static fn () => WhatsAppRules::assertSendable($c['content'], $c['last_inbound_at'], $c['now'], $templates));
            self::assertSame($c['error'] ?? null, $error, $c['name']);
        }
        foreach (self::v('numbered') as $c) {
            self::assertSame($c['text'], WhatsAppRules::numberedText($c['content']), $c['name']);
        }
        foreach (self::v('numbered_replies') as $c) {
            self::assertSame($c['reply_id'], WhatsAppRules::numberedReply($c['content'], $c['reply']), $c['name']);
        }
    }

    public function testWhatsAppRecipients(): void
    {
        $key = hex2bin(self::json('conformance/vectors/communications.json')['fingerprint_key']);
        foreach (self::json('conformance/vectors/communications.json')['recipients'] as $c) {
            if ($c['channel'] !== 'whatsapp') {
                continue;
            }
            $r = Recipient::of('whatsapp', $c['recipient']);
            self::assertSame($c['masked'], $r->masked(), $c['name']);
            self::assertSame($c['fingerprint'], $r->fingerprint($key), $c['name']);
        }
    }

    public function testMediaFetch(): void
    {
        foreach (self::v('media_fetches') as $c) {
            [, $error] = self::attempt(static fn () => ChannelRules::assertMediaFetchable($c['caller_is_handler'], $c['content_type'], $c['status'], $c['ref_present']));
            self::assertSame($c['error'] ?? null, $error, $c['name']);
        }
        foreach (self::v('media_hosts') as $c) {
            self::assertSame($c['allowed'], ChannelRules::mediaUrlAllowed($c['provider'], $c['url']), $c['name']);
        }
        foreach (self::v('media_redirects') as $c) {
            [, $error] = self::attempt(static fn () => ChannelRules::assertMediaRedirects($c['provider'], $c['chain']));
            self::assertSame($c['error'] ?? null, $error, $c['name']);
        }
    }

    public function testMediaSniff(): void
    {
        foreach (self::v('media_checks') as $c) {
            [$out, $error] = self::attempt(static fn () => ChannelRules::mediaCheck($c['claimed'], (string) hex2bin($c['head_hex']), $c['size'], $c['cap'], $c['sha256'], $c['expected_sha256']));
            isset($c['error']) ? self::assertSame($c['error'], $error, $c['name']) : self::assertSame($c['result'], $out, $c['name']);
        }
        foreach (self::v('media_settings') as $c) {
            [, $error] = self::attempt(static fn () => ChannelRules::checkMaxImageBytes($c['max_image_bytes']));
            self::assertSame($c['valid'] ? null : 'VALIDATION_FAILED', $error, $c['name']);
        }
        $settings = self::json('schemas/channels/settings.schema.json')['properties']['max_image_bytes'];
        self::assertSame([$settings['minimum'], $settings['maximum'], $settings['default']],
            [ChannelRules::MIN_MAX_IMAGE_BYTES, ChannelRules::MAX_MAX_IMAGE_BYTES, ChannelRules::DEFAULT_MAX_IMAGE_BYTES]);
        self::assertSame(self::json('schemas/channels/inbound-media.schema.json')['properties']['content_type']['enum'], ChannelRules::IMAGE_TYPES);
    }
}
