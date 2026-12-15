<?php

declare(strict_types=1);

namespace Ilzrv\LaravelSteamAuth\Tests;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Uri;
use Ilzrv\LaravelSteamAuth\SteamAuthenticator;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;

final class SteamRequestsTest extends TestCase
{
    private const STEAM_ID = '76561198019153518';
    private const CALLBACK = 'https://example.test/login';
    private const VALID = "ns:http://specs.openid.net/auth/2.0\nis_valid:true\n";
    private const PROFILE = '{"response":{"players":[{"steamid":"' . self::STEAM_ID . '"}]}}';

    #[DataProvider('levelSettings')]
    public function testOutgoingRequests(bool $withLevel): void
    {
        $this->app['config']->set('steam-auth.api_keys', ['test-key']);
        $this->app['config']->set('steam-auth.getting_level', $withLevel);

        $requests = [];
        $responses = [
            new Response(200, [], self::VALID),
            new Response(200, [], self::PROFILE),
            new Response(200, [], '{"response":{"player_level":0}}'),
        ];
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->exactly($withLevel ? 3 : 2))->method('sendRequest')
            ->willReturnCallback(static function (RequestInterface $request) use (&$requests, $responses): Response {
                $requests[] = $request;

                return $responses[count($requests) - 1];
            });

        $authenticator = $this->authenticator($client);
        $authenticator->auth();

        $this->assertRequest($requests[0], 'https://steamcommunity.com/openid/login', [
            ...$this->openIdParams(),
            'openid.mode' => 'check_authentication',
        ]);
        $this->assertRequest($requests[1], 'https://api.steampowered.com/ISteamUser/GetPlayerSummaries/v0002/', [
            'key' => 'test-key',
            'steamids' => self::STEAM_ID,
        ]);
        if ($withLevel) {
            $this->assertRequest($requests[2], 'https://api.steampowered.com/IPlayerService/GetSteamLevel/v1/', [
                'key' => 'test-key',
                'format' => 'json',
                'steamid' => self::STEAM_ID,
            ]);
        }

        $user = $authenticator->getSteamUser();
        $this->assertSame(self::STEAM_ID, $user->getSteamId());
        $this->assertNull($user->getPersonaName());
        $this->assertSame($withLevel ? 0 : null, $user->getPlayerLevel());
    }

    public static function levelSettings(): array
    {
        return ['profile only' => [false], 'profile and level' => [true]];
    }

    #[DataProvider('invalidJsonResponses')]
    public function testInvalidJsonLeavesUserUnset(string ...$bodies): void
    {
        $this->app['config']->set('steam-auth.getting_level', true);
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->exactly(count($bodies)))->method('sendRequest')
            ->willReturn(...array_map(static fn (string $body) => new Response(200, [], $body), $bodies));

        $authenticator = $this->authenticator($client);
        $this->expectException(JsonException::class);
        try {
            $authenticator->auth();
        } finally {
            $this->assertNull($authenticator->getSteamUser());
        }
    }

    public static function invalidJsonResponses(): array
    {
        return [
            'invalid profile' => [self::VALID, '{'],
            'invalid level' => [self::VALID, self::PROFILE, '{'],
        ];
    }

    public function testNetworkErrorStopsAuthentication(): void
    {
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())->method('sendRequest')
            ->willThrowException($this->createStub(NetworkExceptionInterface::class));

        $this->expectException(NetworkExceptionInterface::class);
        $this->authenticator($client)->auth();
    }

    private function authenticator(ClientInterface $client): SteamAuthenticator
    {
        $uri = new Uri(self::CALLBACK . '?' . http_build_query($this->openIdParams()));

        return new SteamAuthenticator($uri, $client, new HttpFactory());
    }

    private function openIdParams(): array
    {
        $identity = 'https://steamcommunity.com/openid/id/' . self::STEAM_ID;

        return [
            'openid.ns' => 'http://specs.openid.net/auth/2.0',
            'openid.mode' => 'id_res',
            'openid.op_endpoint' => 'https://steamcommunity.com/openid/login',
            'openid.claimed_id' => $identity,
            'openid.identity' => $identity,
            'openid.return_to' => self::CALLBACK,
            'openid.response_nonce' => '2026-01-01T00:00:00Zabc',
            'openid.assoc_handle' => 'handle',
            'openid.signed' => 'op_endpoint,claimed_id,identity,return_to,response_nonce,assoc_handle',
            'openid.sig' => 'abc+/=',
        ];
    }

    private function assertRequest(RequestInterface $request, string $url, array $params): void
    {
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame($url, (string) $request->getUri()->withQuery(''));
        $this->assertEqualsCanonicalizing(
            explode('&', http_build_query($params)),
            explode('&', $request->getUri()->getQuery()),
        );
    }
}
