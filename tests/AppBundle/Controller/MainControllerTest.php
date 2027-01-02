<?php /** @noinspection PhpMultipleClassDeclarationsInspection */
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


/**
 * @backupGlobals disabled
 * @backupStaticAttributes disabled
 */

namespace AppBundle\Controller;

use Biblys\Exception\InvalidConfigurationException;
use Biblys\Exception\UnreachableExternalServiceException;
use Biblys\Service\Cloud\CloudService;
use Biblys\Service\Cloud\CloudSubscription;
use Biblys\Service\Cloud\CloudSubscriptionCalculation;
use Biblys\Service\Cloud\CloudSubscriptionItem;
use Biblys\Service\Cloud\CloudSubscriptionPayment;
use Biblys\Service\Config;
use Biblys\Service\CurrentSite;
use Biblys\Service\CurrentUser;
use Biblys\Service\Mailer;
use Biblys\Service\MetaTagsService;
use Biblys\Test\EntityFactory;
use Biblys\Test\Helpers;
use Biblys\Test\ModelFactory;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Mockery;
use Model\OptionQuery;
use PHPUnit\Framework\TestCase;
use Propel\Runtime\Exception\PropelException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

require_once __DIR__."/../../../tests/setUp.php";

class MainControllerTest extends TestCase
{
    protected function setUp(): void
    {
        OptionQuery::create()->deleteAll();
    }

    /**
     * @throws SyntaxError
     * @throws RuntimeError
     * @throws LoaderError
     * @throws PropelException
     * @throws Exception|\PHPUnit\Framework\MockObject\Exception
     */
    public function testHomeWithDefaultTemplate()
    {
        // given
        $controller = new MainController();
        $request = new Request();
        $site = EntityFactory::createSite();
        $config = new Config();
        $config->set("site", $site->get("site_id"));
        $config->set("environment", "test");
        $mailer = Mockery::mock(Mailer::class);
        $session = new Session();
        $currentSite = CurrentSite::buildFromConfig($config);
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $currentUser = CurrentUser::buildFromRequestAndConfig($request, $config);
        $metaTagsService = $this->createMock(MetaTagsService::class);
        $templateService = Helpers::getTemplateService();

        // when
        $response = $controller->homeAction(
            request: $request,
            session: $session,
            mailer: $mailer,
            config: $config,
            currentSite: $currentSite,
            currentUser: $currentUser,
            urlGenerator: $urlGenerator,
            templateService: $templateService,
            metaTagsService: $metaTagsService,
        );

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should return HTTP 200"
        );
        $this->assertStringContainsString(
            "Bienvenue sur votre nouveau site Biblys",
            $response->getContent(),
            "it should display the home page title message"
        );
    }

    /**
     * @throws PropelException
     * @throws Exception|\PHPUnit\Framework\MockObject\Exception
     */
    public function testHomeAsStaticPage()
    {
        // given
        $controller = new MainController();
        $request = new Request();
        $site = EntityFactory::createSite();
        ModelFactory::createPage([
            "page_title" => "Home",
            "page_url" => "home",
            "content" => "Bienvenue",
        ]);
        $site->setOpt("home", "page:home");
        $config = new Config();
        $config->set("site", $site->get("site_id"));
        $mailer = Mockery::mock(Mailer::class);
        $session = new Session();
        $currentSite = CurrentSite::buildFromConfig($config);
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $currentUser = CurrentUser::buildFromRequestAndConfig($request, $config);
        $metaTagsService = $this->createMock(MetaTagsService::class);
        $templateService = Helpers::getTemplateService();

        // when
        $response = $controller->homeAction(
            request: $request,
            session: $session,
            mailer: $mailer,
            config: $config,
            currentSite: $currentSite,
            currentUser: $currentUser,
            urlGenerator: $urlGenerator,
            templateService: $templateService,
            metaTagsService: $metaTagsService,
        );

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should return HTTP 200"
        );
        $this->assertStringContainsString(
            "Bienvenue",
            $response->getContent(),
            "it should display the home page title message"
        );
    }

    /**
     * @throws PropelException
     * @throws Exception|\PHPUnit\Framework\MockObject\Exception
     */
    public function testHomeWithPostsAndNoBooksConfigured()
    {
        // given
        $controller = new MainController();
        $request = new Request();
        $site = EntityFactory::createSite();
        $site->setOpt("home", "posts");
        $config = new Config();
        $config->set("site", $site->get("site_id"));
        $config->set("environment", "test");
        $mailer = Mockery::mock(Mailer::class);
        $session = new Session();
        $currentSite = CurrentSite::buildFromConfig($config);
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $currentUser = CurrentUser::buildFromRequestAndConfig($request, $config);
        $metaTagsService = $this->createMock(MetaTagsService::class);
        $templateService = Helpers::getTemplateService();

        // when
        $response = $controller->homeAction(
            request: $request,
            session: $session,
            mailer: $mailer,
            config: $config,
            currentSite: $currentSite,
            currentUser: $currentUser,
            urlGenerator: $urlGenerator,
            templateService: $templateService,
            metaTagsService: $metaTagsService,
        );

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should return HTTP 200 even without any book configured"
        );
    }

    /**
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     * @throws TransportExceptionInterface
     * @throws Exception|\PHPUnit\Framework\MockObject\Exception
     */
    public function testContact()
    {
        // given
        $controller = new MainController();
        $request = new Request();
        $request->setMethod("POST");
        $request->headers->set("X-HTTP-METHOD-OVERRIDE", "POST");
        $request->request->set("email", "angry.customer.666.@biblys.fr");
        $request->request->set("name", "Angry Customer");
        $request->request->set("subject", "I'm very angry");
        $request->request->set("message", "WHAT THE F*CK IS HAPPENING?!");
        $request->request->set("phone", "");
        $currentUserService = $this->createMock(CurrentUser::class);
        $currentUserService->method("isAuthenticated")->willReturn(false);
        $config = Config::load();
        $site = ModelFactory::createSite();
        $currentSiteService = $this->createMock(CurrentSite::class);
        $currentSiteService->method("getSite")->willReturn($site);
        $templateService = Helpers::getTemplateService();
        $mailer = $this->createMock(Mailer::class);

        // when
        $response = $controller->contactAction(
            $request,
            $currentUserService,
            $templateService,
            $mailer,
            $config,
            $currentSiteService,
        );

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should return HTTP 200"
        );
        $this->assertStringContainsString(
            "Votre message a bien été envoyé.",
            $response->getContent(),
            "displays a success message"
        );
    }

    /**
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     * @throws TransportExceptionInterface
     * @throws Exception|\PHPUnit\Framework\MockObject\Exception
     */
    public function testContactWithTooShortSubject()
    {
        // given
        $controller = new MainController();
        $request = new Request();
        $request->setMethod("POST");
        $request->headers->set("X-HTTP-METHOD-OVERRIDE", "POST");
        $request->request->set("email", "angry.customer.666.@biblys.fr");
        $request->request->set("name", "Angry Customer");
        $request->request->set("subject", "NOPE");
        $request->request->set("message", "A message long enough to pass the test");
        $request->request->set("phone", "12345678");
        $currentUserService = $this->createMock(CurrentUser::class);
        $currentUserService->method("isAuthenticated")->willReturn(false);
        $config = Config::load();
        $currentSiteService = $this->createMock(CurrentSite::class);
        $templateService = Helpers::getTemplateService();
        $mailer = $this->createMock(Mailer::class);

        // when
        $response = $controller->contactAction(
            $request,
            $currentUserService,
            $templateService,
            $mailer,
            $config,
            $currentSiteService,
        );

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should return HTTP 200"
        );
        $this->assertStringContainsString(
            "Le sujet doit être long d&#039;au moins 6 caractères.",
            $response->getContent(),
            "displays an error message"
        );
    }

    /**
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     * @throws TransportExceptionInterface
     * @throws Exception|\PHPUnit\Framework\MockObject\Exception
     */
    public function testContactWithTooShortBody()
    {
        // given
        $controller = new MainController();
        $request = new Request();
        $request->setMethod("POST");
        $request->headers->set("X-HTTP-METHOD-OVERRIDE", "POST");
        $request->request->set("email", "angry.customer.666.@biblys.fr");
        $request->request->set("name", "Angry Customer");
        $request->request->set("subject", "I'm very angry");
        $request->request->set("message", "Court");
        $request->request->set("phone", "123456789");
        $currentUserService = $this->createMock(CurrentUser::class);
        $currentUserService->method("isAuthenticated")->willReturn(false);
        $config = Config::load();
        $currentSiteService = $this->createMock(CurrentSite::class);
        $templateService = Helpers::getTemplateService();
        $mailer = $this->createMock(Mailer::class);

        // when
        $response = $controller->contactAction(
            $request,
            $currentUserService,
            $templateService,
            $mailer,
            $config,
            $currentSiteService,
        );

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should return HTTP 200"
        );
        $this->assertStringContainsString(
            "Le message doit être long d&#039;au moins 10 caractères.",
            $response->getContent(),
            "displays an error message"
        );
    }

    /**
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     * @throws TransportExceptionInterface
     * @throws Exception|\PHPUnit\Framework\MockObject\Exception
     */
    public function testContactWithFilledHoneyPotField()
    {
        // given
        $controller = new MainController();
        $request = new Request();
        $request->setMethod("POST");
        $request->headers->set("X-HTTP-METHOD-OVERRIDE", "POST");
        $request->request->set("email", "angry.customer.666.@biblys.fr");
        $request->request->set("name", "Angry Customer");
        $request->request->set("subject", "I'm very angry");
        $request->request->set("message", "WHAT THE F*CK");
        $request->request->set("phone", "+33.1.23.45.67.89");
        $currentUserService = $this->createMock(CurrentUser::class);
        $currentUserService->method("isAuthenticated")->willReturn(false);
        $config = Config::load();
        $currentSiteService = $this->createMock(CurrentSite::class);
        $templateService = Helpers::getTemplateService();
        $mailer = $this->createMock(Mailer::class);

        // when
        $response = $controller->contactAction(
            $request,
            $currentUserService,
            $templateService,
            $mailer,
            $config,
            $currentSiteService,
        );

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should return HTTP 200"
        );
        $this->assertStringContainsString(
            "Le message n&#039;a pas pu être envoyé.",
            $response->getContent(),
            "displays an error message"
        );
    }

    /**
     * @throws GuzzleException
     * @throws InvalidConfigurationException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testAdmin()
    {
        // given
        $controller = new MainController();
        $config = new Config();
        $config->set("environment", "test");
        $config->set("cloud", ["expires" => "2020-01-01"]);
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $urlGenerator->method("generate")->willReturn("/");
        $cloud = new CloudService($config, new Client());
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("getOption")->once()->andReturn("1");
        $currentUser->shouldReceive("authAdmin")->once()->andReturn();
        $currentUser->shouldReceive("setOption")->once()->with("last_version_known", BIBLYS_VERSION);
        $currentSite = $this->createMock(CurrentSite::class);
        $currentSite->method("getOption")->with("downloadable_publishers")->willReturn(null);

        // when
        $response = $controller->adminAction($config, $urlGenerator, $cloud, $currentUser, $currentSite);

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should return HTTP 200"
        );
        $this->assertStringContainsString(
            "Administration Biblys",
            $response->getContent(),
            "it should display the title"
        );
        $this->assertStringNotContainsString(
            "Invitations de téléchargement",
            $response->getContent(),
            "hides ebooks section",
        );
    }

    /**
     * @throws PropelException
     * @throws GuzzleException|\PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminDoesNotDisplayUpdateAlertAfterPatchUpdate()
    {
        // given
        [$major, $minor] = explode(".", BIBLYS_VERSION);
        $lastVersionKnown = "$major.$minor.999";

        // when
        $response = $this->_renderAdminForLastVersionKnown($lastVersionKnown);

        // then
        $this->assertStringNotContainsString(
            "Biblys a été mis à jour",
            $response->getContent(),
            "hides update alert",
        );
    }

    /**
     * @throws PropelException
     * @throws GuzzleException|\PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminDisplaysUpdateAlertAfterMinorUpdate()
    {
        // given
        [$major, $minor] = explode(".", BIBLYS_VERSION);
        $lastVersionKnown = $major . "." . ($minor - 1) . ".0";

        // when
        $response = $this->_renderAdminForLastVersionKnown($lastVersionKnown);

        // then
        $this->assertStringContainsString(
            "Biblys a été mis à jour",
            $response->getContent(),
            "displays update alert",
        );
    }

    /**
     * @throws PropelException
     * @throws GuzzleException|\PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminDisplaysUpdateAlertAfterMajorUpdate()
    {
        // given
        [$major, $minor] = explode(".", BIBLYS_VERSION);
        $lastVersionKnown = ($major - 1) . ".$minor.0";

        // when
        $response = $this->_renderAdminForLastVersionKnown($lastVersionKnown);

        // then
        $this->assertStringContainsString(
            "Biblys a été mis à jour",
            $response->getContent(),
            "displays update alert",
        );
    }

    /**
     * @throws PropelException
     * @throws GuzzleException|\PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminDisplaysUpdateAlertOnFirstVisit()
    {
        // given
        $lastVersionKnown = null;

        // when
        $response = $this->_renderAdminForLastVersionKnown($lastVersionKnown);

        // then
        $this->assertStringContainsString(
            "Biblys a été mis à jour",
            $response->getContent(),
            "displays update alert",
        );
    }

    /**
     * @throws PropelException
     * @throws GuzzleException|\PHPUnit\Framework\MockObject\Exception
     */
    private function _renderAdminForLastVersionKnown(?string $lastVersionKnown): Response
    {
        $config = new Config();
        $config->set("environment", "test");
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $urlGenerator->method("generate")->willReturn("/");
        $currentUser = $this->createMock(CurrentUser::class);
        $currentUser->method("getOption")->willReturnCallback(
            fn(string $key) => $key === "last_version_known" ? $lastVersionKnown : null
        );

        return (new MainController())->adminAction(
            $config,
            $urlGenerator,
            new CloudService($config, new Client()),
            $currentUser,
            $this->createMock(CurrentSite::class),
        );
    }

    /**
     * @throws PropelException
     * @throws GuzzleException|\PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminWithoutCloudSubscription()
    {
        // given
        $controller = new MainController();
        $config = new Config();
        $config->set("environment", "test");
        $config->set("cloud", ["customer_id" => "12345"]);
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $urlGenerator->method("generate")->willReturn("/");
        $cloudService = $this->createMock(CloudService::class);
        $cloudService->method("isConfigured")->willReturn(true);
        $cloudService->method("getSubscription")->willReturn(null);
        $currentUser = $this->createMock(CurrentUser::class);
        $currentUser->method("getOption")->willReturn("1");
        $currentSite = $this->createMock(CurrentSite::class);

        // when
        $response = $controller->adminAction(
            $config,
            $urlGenerator,
            $cloudService,
            $currentUser,
            $currentSite
        );

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "returns HTTP 200"
        );
    }

    /**
     * @throws PropelException
     * @throws GuzzleException|\PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminWithUnpaidCloudSubscription()
    {
        // given
        $controller = new MainController();
        $config = new Config();
        $config->set("environment", "test");
        $config->set("cloud", ["customer_id" => "12345"]);
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $urlGenerator->method("generate")->willReturn("/");
        $cloudSubscription = $this->createMock(CloudSubscription::class);
        $cloudSubscription->method("isActive")->willReturn(false);
        $cloudService = $this->createMock(CloudService::class);
        $cloudService->method("isConfigured")->willReturn(true);
        $cloudService->method("getSubscription")->willReturn($cloudSubscription);
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("getOption")->once()->andReturn("1");
        $currentUser->shouldReceive("authAdmin")->once()->andReturn();
        $currentSite = $this->createMock(CurrentSite::class);

        // when
        $response = $controller->adminAction($config, $urlGenerator, $cloudService, $currentUser, $currentSite);

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "returns HTTP 200"
        );
        $this->assertStringContainsString(
            "Votre abonnement Biblys a expiré.",
            $response->getContent(),
            "displays the warning"
        );
        $this->assertStringNotContainsString(
            "Raccourcis",
            $response->getContent(),
            "does not displays admin dashboard"
        );
    }

    /**
     * @throws LoaderError
     * @throws PropelException
     * @throws RuntimeError
     * @throws SyntaxError|\PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminShortcuts()
    {
        // given
        $controller = new MainController();
        $request = new Request();
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $urlGenerator->method("generate")->willReturn("/");
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn();
        $currentUser->shouldReceive("getOption")->once()->with("shortcuts")->andReturn("");

        // when
        $response = $controller->adminShortcutsAction($request, $urlGenerator, $currentUser);

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should return HTTP 200"
        );
        $this->assertStringContainsString(
            "Raccourcis",
            $response->getContent(),
            "it should display the title"
        );
    }

    /**
     * @throws PropelException
     * @throws GuzzleException|\PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminCloud() {
        // given
        $controller = new MainController();
        $request = new Request();
        $config = new Config();
        $config->set("cloud", [
            "domains" => ["paronymie.fr"],
        ]);
        $cloud = $this->createMock(CloudService::class);
        $cloud->method("refreshSubscription")->willReturn(null);
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn();

        // when
        $response = $controller->adminCloud($request, $config, $cloud, $currentUser);

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should return HTTP 200"
        );
        $this->assertStringContainsString(
            "Abonnement Biblys",
            $response->getContent(),
            "it should display the title"
        );
        $this->assertStringContainsString(
            "Aucun abonnement Biblys en cours",
            $response->getContent(),
            "it should display the invite"
        );
    }

    /**
     * @throws PropelException
     * @throws GuzzleException|\PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminCloudWithSubscription() {
        // given
        $controller = new MainController();
        $request = new Request();
        $config = new Config();
        $config->set("cloud", [
            "domains" => ["paronymie.fr"],
        ]);
        $cloud = $this->createMock(CloudService::class);
        $cloud->method("refreshSubscription")->willReturn(new CloudSubscription(
            "active",
        ));
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn();

        // when
        $response = $controller->adminCloud($request, $config, $cloud, $currentUser);

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should return HTTP 200"
        );
        $this->assertStringContainsString(
            "Abonnement Biblys",
            $response->getContent(),
            "it should display the title"
        );
        $this->assertStringContainsString(
            "Domaines inclus : paronymie.fr",
            $response->getContent(),
            "it should display expiration date"
        );
    }

    /**
     * @throws PropelException
     * @throws GuzzleException|\PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminCloudWithUnpaidSubscription() {
        // given
        $controller = new MainController();
        $request = new Request();
        $config = $this->createMock(Config::class);
        $config->method("get")->willReturn(true);
        $cloudSubscription = $this->createMock(CloudSubscription::class);
        $cloudService = $this->createMock(CloudService::class);
        $cloudService->method("refreshSubscription")->willReturn($cloudSubscription);
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn();

        // when
        $response = $controller->adminCloud($request, $config, $cloudService, $currentUser);

        // then
        $this->assertEquals(200, $response->getStatusCode(), "returns HTTP 200");
        $this->assertStringContainsString("Votre abonnement a expiré.", $response->getContent(), "displays warning");
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws InvalidConfigurationException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminWithEbooks()
    {
        // given
        $controller = new MainController();
        $config = new Config();
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $urlGenerator->method("generate")->willReturn("/");
        $cloud = new CloudService($config, new Client());
        $currentUser = $this->createMock(CurrentUser::class);
        $currentUser->method("getOption")->willReturn(null);
        $currentSite = $this->createMock(CurrentSite::class);
        $currentSite->method("getOption")->with("downloadable_publishers")->willReturn("1");

        // when
        $response = $controller->adminAction($config, $urlGenerator, $cloud, $currentUser, $currentSite);

        // then
        $this->assertEquals(200, $response->getStatusCode(), "returns HTTP 200");
        $this->assertStringContainsString(
            "Invitations de téléchargement",
            $response->getContent(),
            "displays the ebooks section"
        );
    }

    /**
     * @throws PropelException
     * @throws GuzzleException
     * @throws Exception|\PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminWithSmtpAlert()
    {
        // given
        $controller = new MainController();
        $config = new Config(["smtp" => null]);
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $urlGenerator->method("generate")->willReturn("/");
        $cloud = $this->createMock(CloudService::class);
        $currentUser = $this->createMock(CurrentUser::class);
        $currentUser->method("getOption")->willReturn(null);
        $currentSite = $this->createMock(CurrentSite::class);

        // when
        $response = $controller->adminAction($config, $urlGenerator, $cloud, $currentUser, $currentSite);

        // then
        $this->assertEquals(200, $response->getStatusCode(), "returns HTTP 200");
        $this->assertStringContainsString(
            "L'envoi de courriel est désactivé car aucun serveur SMTP n'est configuré.",
            $response->getContent(),
            "displays the ebooks section"
        );
    }

    /**
     * @throws GuzzleException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminCloudPortal()
    {
        // given
        $request = new Request();
        $request->query->set("return_url", "return-url");
        $controller = new MainController();
        $cloudService = $this->createMock(CloudService::class);
        $cloudService->method("getPortalUrl")
            ->with("return-url")
            ->willReturn("https://stripe.com/portal?return-url");
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn();
        $urlGenerator = $this->createMock(UrlGenerator::class);

        // when
        $response = $controller->adminCloudPortal($request, $cloudService, $currentUser, $urlGenerator);

        // then
        $this->assertEquals(
            302,
            $response->getStatusCode(),
            "it should return HTTP 302"
        );
        $this->assertEquals(
            "https://stripe.com/portal?return-url",
            $response->getTargetUrl(),
            "it should redirect to the stripe portal"
        );
    }

    /**
     * @throws PropelException|\PHPUnit\Framework\MockObject\Exception
     */
    public function testHotNewsMarkAsRead()
    {
        // given
        $controller = new MainController();
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $urlGenerator
            ->method("generate")
            ->with("main_admin")
            ->willReturn("admin-dashboard-url");
        $currentUser = $this->createMock(CurrentUser::class);
        $currentUser
            ->expects($this->once())
            ->method("setOption")
            ->with("biblys_blog_posts_read_at", $this->anything());
        $currentUser->expects($this->once())->method("authAdmin");

        // when
        $response = $controller->markBiblysBlogPostsAsReadAction($urlGenerator, $currentUser);

        // then
        $this->assertEquals(302, $response->getStatusCode(), "returns HTTP 302");
        $this->assertEquals(
            "admin-dashboard-url",
            $response->getTargetUrl(),
            "redirects to the admin dashboard"
        );
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminCloudWithDetails()
    {
        // given
        $subscription = new CloudSubscription(
            status: "active",
            nextPayment: new CloudSubscriptionPayment(amount: 6000, date: "2027-02-01"),
            items: [
                new CloudSubscriptionItem(name: "Abonnement Biblys", amount: 3500, interval: "month"),
                new CloudSubscriptionItem(name: "Option hébergement (50 Go)", amount: 2000, interval: "month"),
                new CloudSubscriptionItem(name: "Option Axys", amount: 500, interval: "month"),
            ],
            calculation: new CloudSubscriptionCalculation(
                effectiveDate: "2027-02-01",
                salesYear: 2026,
                sales: 30000,
                bracket: 3,
                listPrice: 5000,
                appliedPrice: 3500,
                note: "Tarif <b>réduit</b>",
            ),
        );

        // when
        $content = $this->_getAdminCloudContent($subscription);

        // then
        $text = $this->_toPlainText($content);
        $this->assertStringContainsString("Prochain prélèvement : 60,00 € le 1er février 2027", $text);
        $this->assertStringContainsString("Abonnement Biblys 35,00 € / mois", $text);
        $this->assertStringContainsString("Option hébergement (50 Go) 20,00 € / mois", $text);
        $this->assertStringContainsString("Option Axys 5,00 € / mois", $text);
        $this->assertStringContainsString("Total 60,00 € / mois", $text);
        $this->assertStringContainsString(
            "En 2026, vos ventes en ligne ont atteint 30 000 € (hors frais de port), ce qui correspond au palier 3 "
            . "de la grille tarifaire, à 50,00 € par mois. "
            . "À partir du 1er février 2027, votre abonnement est fixé à 35,00 € par mois.",
            $text
        );
        $this->assertStringContainsString("https://biblys.org/tarifs/", $content);
        $this->assertStringContainsString("Tarif &lt;b&gt;réduit&lt;/b&gt;", $content);
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminCloudWithYearlySubscription()
    {
        // given
        $subscription = new CloudSubscription(status: "active", items: [
            new CloudSubscriptionItem(name: "Abonnement Biblys", amount: 24000, interval: "year"),
        ]);

        // when
        $content = $this->_getAdminCloudContent($subscription);

        // then
        $text = $this->_toPlainText($content);
        $this->assertStringContainsString("Total 240,00 € / an", $text);
        $this->assertStringNotContainsString("/ mois", $text);
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminCloudWithListPrice()
    {
        // given
        $subscription = new CloudSubscription(
            status: "active",
            calculation: new CloudSubscriptionCalculation(
                effectiveDate: "2027-02-01",
                salesYear: 2026,
                sales: 3000,
                bracket: 1,
                listPrice: 2000,
                appliedPrice: 2000,
            ),
        );

        // when
        $content = $this->_getAdminCloudContent($subscription);

        // then
        $text = $this->_toPlainText($content);
        $this->assertStringContainsString(
            "ce qui correspond au palier 1 de la grille tarifaire. "
            . "À partir du 1er février 2027, votre abonnement est fixé à 20,00 € par mois.",
            $text
        );
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminCloudWithoutCalculation()
    {
        // given
        $subscription = new CloudSubscription(status: "active");

        // when
        $content = $this->_getAdminCloudContent($subscription);

        // then
        $this->assertStringNotContainsString("Comment est calculé", $content);
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminCloudWithPastDueSubscription()
    {
        // given
        $subscription = new CloudSubscription(status: "past_due", items: [
            new CloudSubscriptionItem(name: "Abonnement Biblys", amount: 2000, interval: "month"),
        ]);

        // when
        $content = $this->_getAdminCloudContent($subscription);

        // then
        $text = $this->_toPlainText($content);
        $this->assertStringContainsString("alert alert-danger", $content);
        $this->assertStringContainsString(
            "Votre abonnement a expiré. Pour le réactiver, vérifiez votre moyen de paiement.",
            $text
        );
        $this->assertStringContainsString("Abonnement Biblys 20,00 € / mois", $text);
        $this->assertStringNotContainsString("Prochain prélèvement", $text);
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminCloudWhenCloudIsUnreachable()
    {
        // given
        $controller = new MainController();
        $config = new Config(["cloud" => ["public_key" => "PUBLIC"]]);
        $cloud = $this->createMock(CloudService::class);
        $cloud->method("refreshSubscription")->willThrowException(new UnreachableExternalServiceException());
        $currentUser = $this->createMock(CurrentUser::class);

        // when
        $response = $controller->adminCloud(new Request(), $config, $cloud, $currentUser);

        // then
        $content = $response->getContent();
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertStringContainsString("momentanément indisponibles", $content);
        $this->assertStringNotContainsString("Aucun abonnement", $content);
        $this->assertStringNotContainsString("Gérer mon abonnement", $content);
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testAdminCloudPortalWhenCloudIsUnreachable()
    {
        // given
        $controller = new MainController();
        $request = new Request(query: ["return_url" => "return-url"]);
        $cloud = $this->createMock(CloudService::class);
        $cloud->method("getPortalUrl")->willThrowException(new UnreachableExternalServiceException());
        $currentUser = $this->createMock(CurrentUser::class);
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $urlGenerator->method("generate")->with("main_admin_cloud")->willReturn("/admin/cloud");

        // when
        $response = $controller->adminCloudPortal($request, $cloud, $currentUser, $urlGenerator);

        // then
        $this->assertEquals("/admin/cloud", $response->getTargetUrl());
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    private function _getAdminCloudContent(CloudSubscription $subscription): string
    {
        $controller = new MainController();
        $config = new Config(["cloud" => ["public_key" => "PUBLIC"]]);
        $cloud = $this->createMock(CloudService::class);
        $cloud->method("refreshSubscription")->willReturn($subscription);
        $currentUser = $this->createMock(CurrentUser::class);

        $response = $controller->adminCloud(new Request(), $config, $cloud, $currentUser);

        return $response->getContent();
    }

    private function _toPlainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html));

        return preg_replace("/[\s\x{00A0}\x{202F}]+/u", " ", $text);
    }
}
