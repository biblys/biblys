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


namespace AppBundle\Controller;

use Biblys\Service\Config;
use Biblys\Service\CurrentSite;
use Biblys\Service\CurrentUrlService;
use Biblys\Test\ModelFactory;
use Biblys\Service\TemplateService;
use Exception;
use Mockery;
use Model\Map\RedirectionTableMap;
use Model\RedirectionQuery;
use PHPUnit\Framework\TestCase;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\SentrySdk;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Propel\Runtime\Exception\PropelException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

require_once __DIR__ . "/../../setUp.php";

class ErrorControllerTest extends TestCase
{
    /**
     * @throws PropelException
     */
    protected function setUp(): void
    {
        RedirectionQuery::create()->deleteAll();
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandlePageNotFound()
    {
        // given
        $controller = new ErrorController();
        $request = new Request();
        $exception = new ResourceNotFoundException("Page not found");
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->with("publisher_filter")->andReturn(null);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $templateService = Mockery::mock(TemplateService::class);
        $templateService
            ->shouldReceive("renderResponse")
            ->once()
            ->andReturn(new Response("Page not found"));
        $config = Mockery::mock(Config::class);
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $currentUrlService->shouldReceive("getRelativeUrl")->andReturn("/current");
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            404,
            $response->getStatusCode(),
            "it should response with HTTP status 404"
        );
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandlePageNotFoundWithInvalidUtf8Url()
    {
        // given
        $controller = new ErrorController();
        $request = new Request();
        $exception = new ResourceNotFoundException("Page not found");
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldNotReceive("getOption");
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $templateService = Mockery::mock(TemplateService::class);
        $templateService
            ->shouldReceive("renderResponse")
            ->once()
            ->andReturn(new Response("Page not found"));
        $config = Mockery::mock(Config::class);
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $currentUrlService->shouldReceive("getRelativeUrl")->andReturn("/\xC4\xBC\xFF\xFE1.zip");
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            404,
            $response->getStatusCode(),
            "it should respond with HTTP status 404 without querying the database"
        );
    }

    /**
     * @throws SyntaxError
     * @throws RuntimeError
     * @throws LoaderError
     * @throws PropelException
     */
    public function testHandlePageNotFoundMatchingAnArticleUrl()
    {
        // given
        ModelFactory::createArticle(url: "author/article_404");
        $controller = new ErrorController();

        $request = Mockery::mock(Request::class);
        $exception = new ResourceNotFoundException("Page not found");
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->with("publisher_filter")->andReturn(null);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $urlGenerator->shouldReceive("generate")
            ->with("article_show", ["slug" => "author/article_404"])
            ->andReturn("/a/author/article_404");
        $templateService = Mockery::mock(TemplateService::class);
        $templateService
            ->shouldReceive("renderResponse")
            ->once()
            ->andReturn(new Response("Page not found"));
        $config = Mockery::mock(Config::class);
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $currentUrlService->shouldReceive("getRelativeUrl")->andReturn("/author/article_404");
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            301,
            $response->getStatusCode(),
            "responds with HTTP status 301"
        );
        $this->assertEquals(
            "/a/author/article_404",
            $response->headers->get("Location"),
            "redirects to the article url"
        );
    }

    /**
     * @throws SyntaxError
     * @throws RuntimeError
     * @throws LoaderError
     * @throws PropelException
     */
    public function testHandlePageNotFoundMatchingAContributorUrl()
    {
        // given
        ModelFactory::createContributor(firstName: "Great", lastName: "Author");
        $controller = new ErrorController();

        $request = Mockery::mock(Request::class);
        $exception = new ResourceNotFoundException("Page not found");
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->with("publisher_filter")->andReturn(null);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $urlGenerator->shouldReceive("generate")
            ->with("people_show", ["slug" => "great-author"])
            ->andReturn("/p/great-author/");
        $templateService = Mockery::mock(TemplateService::class);
        $templateService
            ->shouldReceive("renderResponse")
            ->once()
            ->andReturn(new Response("Page not found"));
        $config = Mockery::mock(Config::class);
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $currentUrlService->shouldReceive("getRelativeUrl")->andReturn("/great-author/");
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService, $exception
        );

        // then
        $this->assertEquals(
            301,
            $response->getStatusCode(),
            "responds with HTTP status 301"
        );
        $this->assertEquals(
            "/p/great-author/",
            $response->headers->get("Location"),
            "redirects to the article url"
        );
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandlePageNotFoundAsJson()
    {
        // given
        $controller = new ErrorController();
        $request = new Request();
        $request->headers->set("Accept", "application/json");
        $exception = new ResourceNotFoundException("Page not found");
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->with("publisher_filter")->andReturn(null);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $templateService = Mockery::mock(TemplateService::class);
        $config = Mockery::mock(Config::class);
        $config->shouldReceive("get")->with("environment")->andReturn("prod");
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $currentUrlService->shouldReceive("getRelativeUrl")->andReturn("/current");
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            404,
            $response->getStatusCode(),
            "it should response with HTTP status 404"
        );
        $this->assertInstanceOf(
            "Symfony\Component\HttpFoundation\JsonResponse",
            $response,
            "it should return a JsonResponse"
        );
    }

    /**
     * @throws SyntaxError
     * @throws RuntimeError
     * @throws LoaderError
     * @throws PropelException
     */
    public function testHandlePageNotFoundWithRedirection()
    {
        // given
        $site = ModelFactory::createSite();
        $redirection = ModelFactory::createRedirection(oldUrl: "/old-url", newUrl: "/new-url");

        $controller = new ErrorController();
        $request = new Request();
        $exception = new ResourceNotFoundException("Page not found");
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->with("publisher_filter")->andReturn(null);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $templateService = Mockery::mock(TemplateService::class);
        $templateService
            ->shouldReceive("renderResponse")
            ->once()
            ->andReturn(new Response("Page not found"));
        $config = Mockery::mock(Config::class);
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $currentUrlService->shouldReceive("getRelativeUrl")->andReturn("/old-url");
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(301, $response->getStatusCode(), "responds with HTTP status 301");
        $this->assertEquals("/new-url", $response->headers->get("Location"));
        $this->assertNotNull($redirection->getLastUsedAt());
    }


    /**
     * @throws SyntaxError
     * @throws RuntimeError
     * @throws LoaderError
     * @throws PropelException
     */
    public function testHandlePageNotFoundWithRedirectionToTheSameUrl()
    {
        // given
        $redirection = ModelFactory::createRedirection(oldUrl: "/old-url", newUrl: "/new-url");
        RedirectionQuery::create()
            ->filterById($redirection->getId())
            ->update(["NewUrl" => "/old-url"]);
        RedirectionTableMap::clearInstancePool();

        $controller = new ErrorController();
        $request = new Request();
        $exception = new ResourceNotFoundException("Page not found");
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->with("publisher_filter")->andReturn(null);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $templateService = Mockery::mock(TemplateService::class);
        $templateService
            ->shouldReceive("renderResponse")
            ->once()
            ->andReturn(new Response("Page not found"));
        $config = Mockery::mock(Config::class);
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $currentUrlService->shouldReceive("getRelativeUrl")->andReturn("/old-url");
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(404, $response->getStatusCode(), "responds with HTTP status 404");
        $this->assertFalse($response->headers->has("Location"), "does not redirect to the same url");
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandleBadRequest()
    {
        // given
        $controller = new ErrorController();
        $request = new Request();
        $exception = new BadRequestHttpException("Bad request");
        $templateService = Mockery::mock(TemplateService::class);
        $templateService
            ->shouldReceive("renderResponse")
            ->once()
            ->andReturn(new Response("Requête invalide"));
        $currentSite = Mockery::mock(CurrentSite::class);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $config = Mockery::mock(Config::class);
        $config->shouldReceive("environment")->andReturn("prod");
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            400,
            $response->getStatusCode(),
            "it should response with HTTP status 400"
        );
        $this->assertStringContainsString(
            "Requête invalide",
            $response->getContent(),
            "it should response with HTTP status 400"
        );
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandleUnauthorized()
    {
        // given
        $controller = new ErrorController();
        $request = new Request();
        $exception = new UnauthorizedHttpException("User should login.");
        $currentSite = Mockery::mock(CurrentSite::class);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $urlGenerator->shouldReceive("generate")
            ->with("user_login", [
                "return_url" => "/current",
            ])
            ->andReturn("/user/login?return_url=/current");
        $templateService = Mockery::mock(TemplateService::class);
        $templateService
            ->shouldReceive("renderResponse")
            ->once()
            ->andReturn(new Response("Erreur d'authentification"));
        $config = Mockery::mock(Config::class);
        $config->shouldReceive("environment")->andReturn("prod");
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $currentUrlService->shouldReceive("getRelativeUrl")
            ->andReturn("/current");
        $flashBag = Mockery::mock(FlashBag::class);
        $flashBag->shouldReceive("add")
            ->with("info", "Vous devez vous connecter pour continuer.");
        $session = Mockery::mock(Session::class);
        $session->shouldReceive("getFlashBag")->andReturn($flashBag);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            302,
            $response->getStatusCode(),
            "it should response with HTTP status 401"
        );
        $this->assertEquals(
            "/user/login?return_url=/current",
            $response->headers->get("Location"),
        );
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandleAccessDenied()
    {
        // given
        $controller = new ErrorController();
        $request = new Request();
        $exception = new AccessDeniedHttpException("Access if forbidden for user.");
        $currentSite = Mockery::mock(CurrentSite::class);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $templateService = Mockery::mock(TemplateService::class);
        $templateService
            ->shouldReceive("renderResponse")
            ->once()
            ->andReturn(new Response("Accès refusé"));
        $config = Mockery::mock(Config::class);
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            403,
            $response->getStatusCode(),
            "responds with HTTP status 403"
        );
        $this->assertStringContainsString(
            "Accès refusé",
            $response->getContent(),
            "returns the error title"
        );
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testMethodNotAllowedAsJson()
    {
        // given
        $controller = new ErrorController();
        $request = new Request();
        $request->headers->set("Accept", "application/json");
        $exception = new MethodNotAllowedHttpException(["GET"], "Method PUT is not allowed");
        $currentSite = Mockery::mock(CurrentSite::class);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $templateService = Mockery::mock(TemplateService::class);
        $config = Mockery::mock(Config::class);
        $config->shouldReceive("get")->with("environment")->andReturn("prod");
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            405,
            $response->getStatusCode(),
            "it should response with HTTP status 405"
        );
        $this->assertInstanceOf(
            "Symfony\Component\HttpFoundation\JsonResponse",
            $response,
            "it should return a JsonResponse"
        );
        $this->assertStringContainsString(
            "Method PUT is not allowed",
            $response->getContent(),
            "it should contain error message"
        );
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandleConflictAsJson()
    {
        // given
        $controller = new ErrorController();
        $request = new Request();
        $request->headers->set("Accept", "application/json");
        $exception = new ConflictHttpException("Cannot add article to cart because it is unavailable.");
        $currentSite = Mockery::mock(CurrentSite::class);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $templateService = Mockery::mock(TemplateService::class);
        $config = Mockery::mock(Config::class);
        $config->shouldReceive("get")->with("environment")->andReturn("prod");
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            409,
            $response->getStatusCode(),
            "it should response with HTTP status 409"
        );
        $this->assertInstanceOf(
            "Symfony\Component\HttpFoundation\JsonResponse",
            $response,
            "it should return a JsonResponse"
        );
        $this->assertStringContainsString(
            "Cannot add article to cart because it is unavailable.",
            $response->getContent(),
            "it should contain error message"
        );
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandleServerError()
    {
        // given
        $controller = new ErrorController();
        $request = new Request();
        $exception = new Exception("An error occurred");
        $currentSite = Mockery::mock(CurrentSite::class);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $templateService = Mockery::mock(TemplateService::class);
        $templateService
            ->shouldReceive("renderResponse")
            ->once()
            ->withArgs(fn(string $template, array $context) => $context["showDetails"] === false)
            ->andReturn(new Response("An error occurred"));
        $config = Mockery::mock(Config::class);
        $config->shouldReceive("get")->with("environment")->andReturn("prod");
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            500,
            $response->getStatusCode(),
            "it should response with HTTP status 500"
        );
        $this->assertStringContainsString("An error occurred", $response->getContent());
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandleServerErrorShowsDetailsInDevEnvironment()
    {
        // given
        $controller = new ErrorController();
        $templateService = Mockery::mock(TemplateService::class);
        $templateService
            ->shouldReceive("renderResponse")
            ->once()
            ->withArgs(fn(string $template, array $context) => $context["showDetails"] === true)
            ->andReturn(new Response("An error occurred"));
        $config = Mockery::mock(Config::class);
        $config->shouldReceive("get")->with("environment")->andReturn("dev");

        // when
        $response = $controller->exception(
            new Request(),
            $config,
            Mockery::mock(CurrentSite::class),
            Mockery::mock(CurrentUrlService::class),
            Mockery::mock(UrlGenerator::class),
            Mockery::mock(Session::class),
            $templateService,
            new Exception("An error occurred"),
        );

        // then
        $this->assertEquals(500, $response->getStatusCode());
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandleServerErrorSendsTheExceptionToSentry()
    {
        // given
        $sentryTransport = new class implements TransportInterface {
            public array $events = [];

            public function send(Event $event): Result
            {
                $this->events[] = $event;
                return new Result(ResultStatus::success(), $event);
            }

            public function close(?int $timeout = null): Result
            {
                return new Result(ResultStatus::success());
            }
        };
        $sentryClient = ClientBuilder::create(["dsn" => "https://key@sentry.example.com/1", "default_integrations" => false])
            ->setTransport($sentryTransport)
            ->getClient();
        SentrySdk::init($sentryClient);

        $templateService = Mockery::mock(TemplateService::class);
        $templateService->shouldReceive("renderResponse")->andReturn(new Response("An error occurred"));

        $config = Mockery::mock(Config::class);
        $config->shouldReceive("get")->with("environment")->andReturn("prod");

        // when
        (new ErrorController())->exception(
            new Request(),
            $config,
            Mockery::mock(CurrentSite::class),
            Mockery::mock(CurrentUrlService::class),
            Mockery::mock(UrlGenerator::class),
            Mockery::mock(Session::class),
            $templateService,
            new Exception("Order 123 could not be saved"),
        );

        // then
        SentrySdk::getClient()->flush();
        $this->assertCount(1, $sentryTransport->events, "it should send one event to Sentry");
        $exceptions = $sentryTransport->events[0]->getExceptions();
        $this->assertEquals("Order 123 could not be saved", $exceptions[0]->getValue());
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandleServerErrorDoesNotLogFunctionArgumentsInTheTrace()
    {
        // given
        ini_set("zend.exception_ignore_args", "0");
        $logFile = __DIR__ . "/../../../app/logs/errors.log";
        $linesBefore = file_exists($logFile) ? count(file($logFile)) : 0;
        $templateService = Mockery::mock(TemplateService::class);
        $templateService->shouldReceive("renderResponse")->andReturn(new Response("An error occurred"));
        $throwingFunction = function (string $hugeArgument) {
            throw new Exception("Something failed");
        };
        try {
            $throwingFunction("SECRET-ARGUMENT-THAT-MUST-NOT-BE-LOGGED");
        } catch (Exception $exception) {
        }

        $config = Mockery::mock(Config::class);
        $config->shouldReceive("get")->with("environment")->andReturn("prod");

        // when
        (new ErrorController())->exception(
            new Request(),
            $config,
            Mockery::mock(CurrentSite::class),
            Mockery::mock(CurrentUrlService::class),
            Mockery::mock(UrlGenerator::class),
            Mockery::mock(Session::class),
            $templateService,
            $exception,
        );

        // then
        $newLines = array_slice(file($logFile), $linesBefore);
        $this->assertStringContainsString("Something failed", implode("", $newLines));
        $this->assertStringNotContainsString("SECRET-ARGUMENT-THAT-MUST-NOT-BE-LOGGED", implode("", $newLines));
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandleServerErrorAsJson()
    {
        // given
        $controller = new ErrorController();
        $request = new Request();
        $request->headers->set("Accept", "application/json");
        $exception = new Exception("An error occurred");
        $currentSite = Mockery::mock(CurrentSite::class);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $config = Mockery::mock(Config::class);
        $config->shouldReceive("get")->with("environment")->andReturn("dev");
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $session = Mockery::mock(Session::class);
        $templateService = Mockery::mock(TemplateService::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            500,
            $response->getStatusCode(),
            "it should response with HTTP status 500"
        );
        $this->assertEquals("application/json", $response->headers->get("Content-Type"));
        $json = json_decode($response->getContent(), true);
        $this->assertEquals("An error occurred", $json["error"]["message"]);
        $this->assertEquals("Exception", $json["error"]["exception"]);
        $this->assertStringContainsString(
            "/tests/AppBundle/Controller/ErrorControllerTest.php",
            $json["error"]["file"]
        );
        $this->assertArrayHasKey("line", $json["error"]);
        $this->assertIsArray($json["error"]["trace"]);
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandleServerErrorAsJsonInProductionEnvironment()
    {
        // given
        $controller = new ErrorController();
        $request = new Request();
        $request->headers->set("Accept", "application/json");
        $exception = new Exception("An error occurred");
        $currentSite = Mockery::mock(CurrentSite::class);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $config = Mockery::mock(Config::class);
        $config->shouldReceive("get")->with("environment")
            ->andReturn("prod");
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $session = Mockery::mock(Session::class);
        $templateService = Mockery::mock(TemplateService::class);


        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            500,
            $response->getStatusCode(),
            "it should response with HTTP status 500"
        );
        $this->assertEquals("application/json", $response->headers->get("Content-Type"));
        $json = json_decode($response->getContent(), true);
        $this->assertEquals("An internal error occurred.", $json["error"]["message"]);
        $this->assertStringNotContainsString("An error occurred", $response->getContent());
        $this->assertArrayNotHasKey("exception", $json["error"]);
        $this->assertArrayNotHasKey("file", $json["error"]);
        $this->assertArrayNotHasKey("line", $json["error"]);
        $this->assertArrayNotHasKey("trace", $json["error"]);
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHandleServiceUnavailable()
    {
        // given
        $controller = new ErrorController();
        $request = new Request();
        $exception = new ServiceUnavailableHttpException(60);
        $currentSite = Mockery::mock(CurrentSite::class);
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $templateService = Mockery::mock(TemplateService::class);
        $templateService
            ->shouldReceive("renderResponse")
            ->once()
            ->andReturn(new Response("Service temporairement indisponible"));
        $config = Mockery::mock(Config::class);
        $config->shouldReceive("environment")->andReturn("prod");
        $currentUrlService = Mockery::mock(CurrentUrlService::class);
        $session = Mockery::mock(Session::class);

        // when
        $response = $controller->exception(
            $request,
            $config,
            $currentSite,
            $currentUrlService,
            $urlGenerator,
            $session,
            $templateService,
            $exception
        );

        // then
        $this->assertEquals(
            503,
            $response->getStatusCode(),
            "it should response with HTTP status 500"
        );
        $this->assertStringContainsString(
            "Service temporairement indisponible",
            $response->getContent()
        );
        $this->assertEquals(
            60,
            $response->headers->get("Retry-After"),
            "it should include Retry-After header"
        );
    }
}
