<?php

declare(strict_types=1);

namespace IndianOpinion\PromptLibrary\Tests\Integration;

use IndianOpinion\LlmJson\Testing\MockTransport;
use IndianOpinion\PromptLibrary\Admin\Screens;
use IndianOpinion\PromptLibrary\Runner\GatewayCall;
use IndianOpinion\PromptLibrary\Runner\LlmJsonGateway;
use IndianOpinion\PromptLibrary\Runner\Runner;
use IndianOpinion\PromptLibrary\Tests\TestCase;
use IndianOpinion\PromptLibrary\WordPress\ProviderAddress;
use IndianOpinion\PromptLibrary\WordPress\Settings;

/**
 * The generic provider's base URL may not point the server, with the key,
 * at a loopback, private, link-local or reserved address unless the site
 * opts in (issue 24). No DNS lookup or network call is made here.
 */
final class ProviderAddressTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ProviderAddress::useResolver(static fn (string $host): array => match ($host) {
            'api.example.com' => ['93.184.215.14'],
            'internal.example.com' => ['93.184.215.14', '10.0.0.7'],
            'metadata.example.com' => ['169.254.169.254'],
            'v6.example.com' => ['fd00::1'],
            default => [],
        });
    }

    protected function tearDown(): void
    {
        ProviderAddress::useResolver(null);
        parent::tearDown();
    }

    public function testNonPublicAddressesAreRefused(): void
    {
        $refused = [
            'https://127.0.0.2:8956/v1',
            'https://127.0.0.1/v1',
            'https://localhost/v1',
            'http://localhost:11434/v1',
            'https://[::1]/v1',
            'https://10.1.2.3/v1',
            'https://172.16.0.1/v1',
            'https://192.168.1.10/v1',
            'https://169.254.169.254/latest',
            'https://100.64.0.1/v1',
            'https://[fd00::1]/v1',
            'https://[fe80::1]/v1',
            'https://[::ffff:127.0.0.1]/v1',
            'https://0.0.0.0/v1',
            'https://internal.example.com/v1',
            'https://metadata.example.com/v1',
            'https://v6.example.com/v1',
        ];
        foreach ($refused as $url) {
            self::assertNotNull(ProviderAddress::refusal($url, false), $url);
        }
        self::assertNull(ProviderAddress::refusal('https://api.example.com/v1', true));
        self::assertNull(ProviderAddress::refusal('https://93.184.215.14/v1', true));
        // A host that does not resolve may be saved, but is refused before a call.
        self::assertNull(ProviderAddress::refusal('https://nowhere.example.com/v1', false));
        self::assertNotNull(ProviderAddress::refusal('https://nowhere.example.com/v1', true));
    }

    public function testTheFilterAllowsASelfHostedProvider(): void
    {
        add_filter('promptlib_allow_local_provider', static fn (bool $allow, string $url): bool => str_starts_with($url, 'http://localhost:11434/'), 10, 2);
        self::assertNull(ProviderAddress::refusal('http://localhost:11434/v1', true));
        self::assertNotNull(ProviderAddress::refusal('https://169.254.169.254/latest', true));
    }

    public function testSettingsScreenRefusesAPrivateBaseUrl(): void
    {
        $screens = new Screens($this->plugin);
        $post = ['settings' => ['provider_kind' => 'generic', 'base_url' => 'https://127.0.0.2:8956/v1', 'models' => 'a/b']];
        $result = $screens->saveSettings($post);
        self::assertFalse($result['ok']);
        self::assertStringStartsWith('base_url', $result['errors'][0]);
        self::assertFalse(get_option(Settings::OPTION));

        $post['settings']['base_url'] = 'https://api.example.com/v1';
        self::assertTrue($screens->saveSettings($post)['ok']);
        self::assertSame('https://api.example.com/v1', Settings::load()->baseUrl());
    }

    public function testGatewayRefusesBeforeSendingTheKey(): void
    {
        $this->configureRunner(['provider_kind' => 'generic', 'base_url' => 'https://internal.example.com/v1']);
        $transport = new MockTransport(MockTransport::completion(['answer' => 'Hello.']));
        $call = new GatewayCall('prompt-test', 'generic', 'test/model', 'System.', 'User.', 'answer', Runner::textSchema(), null, 100, 10.0);
        $response = (new LlmJsonGateway($transport))->call($call);
        self::assertFalse($response->ok);
        self::assertSame('configuration', $response->errorKind);
        self::assertNull($transport->lastRequest());

        $this->configureRunner(['provider_kind' => 'generic', 'base_url' => 'https://api.example.com/v1']);
        $response = (new LlmJsonGateway($transport))->call($call);
        self::assertTrue($response->ok, $response->detail);
    }
}
