<?php
/*
 * Copyright (C) 2024 Clément Latzarus
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, version 3.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */


namespace Biblys\Service\Cloud;

use Biblys\Exception\UnreachableExternalServiceException;
use Biblys\Service\Config;
use Biblys\Test\SentrySpy;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use MatthiasMullie\Scrapbook\Adapters\MemoryStore;
use MatthiasMullie\Scrapbook\Psr16\SimpleCache;
use Mockery;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

class CloudServiceTest extends TestCase
{
    /**
     * @throws Exception
     */
    public function testIsConfiguredReturnsFalseWhenConfigIsMissing()
    {
        // given
        $cloudConfig = ["expires" => "2020-01-01"];
        $config = new Config(["cloud" => $cloudConfig]);
        $httpClient = Mockery::mock(Client::class);
        $cloud = new CloudService($config, $httpClient);

        // when
        $isConfigured = $cloud->isConfigured();

        // then
        $this->assertFalse($isConfigured);
    }

    /**
     * @throws Exception
     */
    public function testIsConfiguredReturnsTrueWhenConfigIsPresent()
    {
        // given
        $cloudConfig = ["public_key" => "cus_abcd1234"];
        $config = new Config(["cloud" => $cloudConfig]);
        $httpClient = Mockery::mock(Client::class);
        $cloud = new CloudService($config, $httpClient);

        // when
        $isConfigured = $cloud->isConfigured();

        // then
        $this->assertTrue($isConfigured);
    }

    /** getSubscription */

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetSubscription(): void
    {
        // given
        $cloudConfig = ["public_key" => "PUBLIC", "secret_key" => "SECRET"];
        $config = new Config(["cloud" => $cloudConfig]);
        $httpClient = Mockery::mock(Client::class);
        $body = Mockery::mock(StreamInterface::class);
        $body->shouldReceive("__toString")->andReturn(json_encode([
            "id" => 1,
            "status" => "active",
            "nextPayment" => ["amount" => 3500, "date" => "2027-02-01"],
        ]));
        $response = Mockery::mock(ResponseInterface::class);
        $response->shouldReceive("getBody")
            ->with()
            ->andReturn($body);
        $httpClient->shouldReceive("request")
            ->with("GET", "https://cloud.biblys.fr/api/stripe/subscription", [
                "auth" => ["PUBLIC", "SECRET"],
                "timeout" => 5,
            ])->andReturn($response);

        $cloud = new CloudService($config, $httpClient);

        // when
        $subscription = $cloud->getSubscription();

        // then
        $this->assertEquals(
            new CloudSubscription(
                status: "active",
                nextPayment: new CloudSubscriptionPayment(amount: 3500, date: "2027-02-01"),
            ),
            $subscription
        );
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetSubscriptionReportsServerError(): void
    {
        // given
        $sentry = SentrySpy::install();
        $cloudConfig = ["public_key" => "PUBLIC", "secret_key" => "SECRET"];
        $config = new Config(["cloud" => $cloudConfig]);
        $request = Mockery::mock(RequestInterface::class);
        $response = Mockery::mock(ResponseInterface::class);
        $response->shouldReceive("getStatusCode")->andReturn(500);
        $exception = new ServerException("Internal Server Error", $request, $response);
        $httpClient = Mockery::mock(Client::class);
        $httpClient->shouldReceive("request")
            ->andThrow($exception);

        $cloud = new CloudService($config, $httpClient);

        // when
        $subscription = $cloud->getSubscription();

        // then
        $this->assertNull($subscription);
        $reportedMessages = $sentry->getReportedExceptionMessages();
        $this->assertSame(["Biblys Cloud est injoignable : Internal Server Error"], $reportedMessages);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetSubscriptionReports401Error(): void
    {
        // given
        $sentry = SentrySpy::install();
        $cloudConfig = ["public_key" => "PUBLIC", "secret_key" => "SECRET"];
        $config = new Config(["cloud" => $cloudConfig]);
        $request = Mockery::mock(RequestInterface::class);
        $response = Mockery::mock(ResponseInterface::class);
        $response->shouldReceive("getStatusCode")->andReturn(401);
        $exception = new ClientException("Unauthorized", $request, $response);
        $httpClient = Mockery::mock(Client::class);
        $httpClient->shouldReceive("request")
            ->andThrow($exception);

        $cloud = new CloudService($config, $httpClient);

        // when
        $subscription = $cloud->getSubscription();

        // then
        $this->assertNull($subscription);
        $reportedMessages = $sentry->getReportedExceptionMessages();
        $this->assertSame(["Biblys Cloud a refusé les identifiants du site."], $reportedMessages);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetSubscriptionReportsConnectionError(): void
    {
        // given
        $sentry = SentrySpy::install();
        $cloudConfig = ["public_key" => "PUBLIC", "secret_key" => "SECRET"];
        $config = new Config(["cloud" => $cloudConfig]);
        $request = Mockery::mock(RequestInterface::class);
        $exception = new ConnectException("Connection refused", $request);
        $httpClient = Mockery::mock(Client::class);
        $httpClient->shouldReceive("request")->andThrow($exception);

        $cloud = new CloudService($config, $httpClient);

        // when
        $subscription = $cloud->getSubscription();

        // then
        $this->assertNull($subscription);
        $reportedMessages = $sentry->getReportedExceptionMessages();
        $this->assertSame(["Biblys Cloud est injoignable : Connection refused"], $reportedMessages);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetSubscriptionQueriesUnreachableCloudOnlyOnce(): void
    {
        // given
        $cloudConfig = ["public_key" => "PUBLIC", "secret_key" => "SECRET"];
        $config = new Config(["cloud" => $cloudConfig]);
        $request = Mockery::mock(RequestInterface::class);
        $exception = new ConnectException("Connection timed out", $request);
        $httpClient = $this->createMock(Client::class);
        $httpClient->expects($this->once())->method("request")->willThrowException($exception);

        $cloud = new CloudService($config, $httpClient);

        // when
        $cloud->getSubscription();
        $subscription = $cloud->getSubscription();

        // then
        $this->assertNull($subscription);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetSubscriptionReportsInvalidResponse(): void
    {
        // given
        $sentry = SentrySpy::install();
        $cloudConfig = ["public_key" => "PUBLIC", "secret_key" => "SECRET"];
        $config = new Config(["cloud" => $cloudConfig]);
        $response = new Response(200, [], "<html>Maintenance</html>");
        $httpClient = Mockery::mock(Client::class);
        $httpClient->shouldReceive("request")->andReturn($response);

        $cloud = new CloudService($config, $httpClient);

        // when
        $subscription = $cloud->getSubscription();

        // then
        $this->assertNull($subscription);
        $reportedMessages = $sentry->getReportedExceptionMessages();
        $this->assertSame(["Biblys Cloud a renvoyé une réponse invalide."], $reportedMessages);
    }

    /** refreshSubscription */

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testRefreshSubscriptionIgnoresCache(): void
    {
        // given
        $config = new Config(["cloud" => ["public_key" => "PUBLIC", "secret_key" => "SECRET"]]);
        $cache = new SimpleCache(new MemoryStore());
        $cache->set("cloud_subscription", ["id" => "sub_1234", "status" => "active"]);
        $response = new Response(200, [], json_encode(["id" => "sub_1234", "status" => "past_due"]));
        $httpClient = Mockery::mock(Client::class);
        $httpClient->shouldReceive("request")->andReturn($response);
        $cloud = new CloudService($config, $httpClient, $cache);

        // when
        $subscription = $cloud->refreshSubscription();

        // then
        $this->assertFalse($subscription->isActive());
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testRefreshSubscriptionUpdatesCache(): void
    {
        // given
        $config = new Config(["cloud" => ["public_key" => "PUBLIC", "secret_key" => "SECRET"]]);
        $cache = new SimpleCache(new MemoryStore());
        $cache->set("cloud_subscription", ["id" => "sub_1234", "status" => "active"]);
        $response = new Response(200, [], json_encode(["id" => "sub_1234", "status" => "past_due"]));
        $httpClient = $this->createMock(Client::class);
        $httpClient->expects($this->once())->method("request")->willReturn($response);
        $cloud = new CloudService($config, $httpClient, $cache);
        $cloud->refreshSubscription();
        $nextRequestCloud = new CloudService($config, $httpClient, $cache);

        // when
        $subscription = $nextRequestCloud->getSubscription();

        // then
        $this->assertFalse($subscription->isActive());
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testRefreshSubscriptionWithoutSubscription(): void
    {
        // given
        $config = new Config(["cloud" => ["public_key" => "PUBLIC", "secret_key" => "SECRET"]]);
        $httpClient = Mockery::mock(Client::class);
        $httpClient->shouldReceive("request")->andReturn(new Response(200, [], "{}"));
        $cloud = new CloudService($config, $httpClient);

        // when
        $subscription = $cloud->refreshSubscription();

        // then
        $this->assertNull($subscription);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testRefreshSubscriptionKeepsCacheWhenCloudIsUnreachable(): void
    {
        // given
        $config = new Config(["cloud" => ["public_key" => "PUBLIC", "secret_key" => "SECRET"]]);
        $cachedResponse = ["id" => "sub_1234", "status" => "active"];
        $cache = new SimpleCache(new MemoryStore());
        $cache->set("cloud_subscription", $cachedResponse);
        $request = new Request("GET", "https://cloud.biblys.fr");
        $exception = new ConnectException("Connection refused", $request);
        $httpClient = Mockery::mock(Client::class);
        $httpClient->shouldReceive("request")->andThrow($exception);
        $cloud = new CloudService($config, $httpClient, $cache);

        // when
        $thrownException = null;
        try {
            $cloud->refreshSubscription();
        } catch (UnreachableExternalServiceException $exception) {
            $thrownException = $exception;
        }

        // then
        $this->assertNotNull($thrownException);
        $this->assertSame($cachedResponse, $cache->get("cloud_subscription"));
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testRefreshSubscriptionThrowsWhenCredentialsAreRefused(): void
    {
        // given
        $config = new Config(["cloud" => ["public_key" => "PUBLIC", "secret_key" => "WRONG"]]);
        $request = new Request("GET", "https://cloud.biblys.fr");
        $exception = new ClientException("Unauthorized", $request, new Response(401));
        $httpClient = Mockery::mock(Client::class);
        $httpClient->shouldReceive("request")->andThrow($exception);
        $cloud = new CloudService($config, $httpClient);

        // then
        $this->expectException(UnreachableExternalServiceException::class);
        $this->expectExceptionMessage("Biblys Cloud a refusé les identifiants du site.");

        // when
        $cloud->refreshSubscription();
    }
}
