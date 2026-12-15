<?php

declare(strict_types=1);

namespace Ilzrv\LaravelSteamAuth\Tests;

use Ilzrv\LaravelSteamAuth\Exceptions\Authentication\AuthenticationException;
use Ilzrv\LaravelSteamAuth\Exceptions\Validation\InvalidQueryValidationException;
use Ilzrv\LaravelSteamAuth\Exceptions\Validation\InvalidReturnToValidationException;
use Ilzrv\LaravelSteamAuth\SteamAuthenticator;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Exception;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\UriInterface;

final class AuthValidationTest extends TestCase
{
    #[DataProvider('provideRequiredParams')]
    public function testAuthValidation(string $param, string $query): void
    {
        $uri = $this->createMock(UriInterface::class);
        $uri->expects($this->once())->method('getQuery')->willReturn($query);

        $steamAuth = new SteamAuthenticator(
            $uri,
            $this->createStub(ClientInterface::class),
            $this->createStub(RequestFactoryInterface::class),
        );

        $this->expectException(InvalidQueryValidationException::class);
        $this->expectExceptionMessage('The "' . $param . '" parameter is required');

        $steamAuth->auth();
    }

    public static function provideRequiredParams(): array
    {
        return [
            ['openid_assoc_handle', self::buildHttpQuery('openid_assoc_handle')],
            ['openid_signed', self::buildHttpQuery('openid_signed')],
            ['openid_sig', self::buildHttpQuery('openid_sig')],
            ['openid_return_to', self::buildHttpQuery('openid_return_to')],
            ['openid_claimed_id', self::buildHttpQuery('openid_claimed_id')],
        ];
    }

    public function testCancelledLoginStopsBeforeContactingSteam(): void
    {
        $uri = $this->createStub(UriInterface::class);
        $uri->method('getQuery')->willReturn('openid.mode=cancel');

        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->never())->method('sendRequest');

        $authenticator = new SteamAuthenticator(
            $uri,
            $client,
            $this->createStub(RequestFactoryInterface::class),
        );

        $this->expectException(InvalidQueryValidationException::class);
        $authenticator->auth();
    }

    /**
     * @throws Exception
     * @throws ClientExceptionInterface
     * @throws InvalidQueryValidationException
     * @throws AuthenticationException
     * @throws JsonException
     */
    public function testValidateReturnToUrl(): void
    {
        $uri = $this->createMock(UriInterface::class);
        $uri->expects($this->exactly(2))->method('getQuery')->willReturn(self::buildHttpQuery());

        $steamAuth = new SteamAuthenticator(
            $uri,
            $this->createStub(ClientInterface::class),
            $this->createStub(RequestFactoryInterface::class),
        );

        $this->expectException(InvalidReturnToValidationException::class);
        $this->expectExceptionMessage('openid_return_to does not match redirect url');

        $steamAuth->auth();
    }
}
