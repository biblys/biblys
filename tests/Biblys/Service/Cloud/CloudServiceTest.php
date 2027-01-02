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

use Biblys\Service\Config;
use Biblys\Test\SentrySpy;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Psr7\Response;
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
}
