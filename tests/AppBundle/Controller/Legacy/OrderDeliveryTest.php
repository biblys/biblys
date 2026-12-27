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


namespace AppBundle\Controller\Legacy;

use Biblys\Data\ArticleType;
use Biblys\Exception\UnreachableExternalServiceException;
use Biblys\Service\Config;
use Biblys\Service\CurrentSite;
use Biblys\Service\CurrentUser;
use Biblys\Service\Mailer;
use Biblys\Service\MailingList\MailingListInterface;
use Biblys\Service\MailingList\MailingListService;
use Biblys\Test\SentrySpy;
use Brevo\Exceptions\BrevoApiException;
use Biblys\Service\QueryParamsService;
use Biblys\Test\ModelFactory;
use EntityManager;
use Mockery;
use Model\OrderQuery;
use Model\StockQuery;
use Model\User;
use OrderManager;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Propel\Runtime\Exception\PropelException;
use ShippingManager;
use SiteManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;

require_once __DIR__ . "/../../../setUp.php";

class OrderDeliveryTest extends TestCase
{

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidatingAnOrder()
    {
        // given
        $controller = require __DIR__ . "/../../../../controllers/common/php/order_delivery.php";

        $site = ModelFactory::createSite();
        $siteManager = new SiteManager();
        $GLOBALS["LEGACY_CURRENT_SITE"] = $siteManager->getById($site->getId());
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle();
        ModelFactory::createStockItem(article: $article, cart: $cart);
        $shipping = ModelFactory::createShippingOption(type: "colissimo");
        $_POST["order_email"] = "customer@biblys.fr";
        $_POST["order_firstname"] = "Barnabé";
        $_POST["order_lastname"] = "Famagouste";
        $_POST["country_id"] = 1;
        $country = ModelFactory::createCountry();

        $queryParamsService = Mockery::mock(QueryParamsService::class);
        $queryParamsService->shouldReceive("parse");
        $queryParamsService->shouldReceive("getInteger")->with("country_id")
            ->andReturn($country->getId());
        $queryParamsService->shouldReceive("getInteger")->with("shipping_id")
            ->andReturn($shipping->getId());

        $request = new Request();
        $request->setMethod("POST");
        $request->headers->set("X-HTTP-METHOD-OVERRIDE", "POST");
        $request->query->set("page", "order_delivery");
        $request->request->set("order_firstname", "Barnabé");
        $request->request->set("order_lastname", "Famagouste");
        $request->request->set("order_address1", "123 rue des Peupliers");
        $request->request->set("order_postalcode", "69009");
        $request->request->set("order_city", "Lyon");
        $request->request->set("order_email", "customer@biblys.fr");
        $request->request->set("country_id", 1);
        $request->request->set("cgv_checkbox", 1);

        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")->andReturn(true);

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("hasOptionEnabled")->andReturn(false);
        $urlGenerator = $this->createMock(UrlGenerator::class);

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("getCart")->andReturn($cart);
        $currentUser->shouldReceive("isAuthenticated")->andReturn(false);
        $currentUser->shouldReceive("getUser")->andReturn(null);

        $config = new Config();

        // when
        $response = $controller($request, $currentSite, $urlGenerator, $currentUser, $mailer, $queryParamsService, $config, new MailingListService($config));

        // then
        $om = new OrderManager();
        $order = $om->get(["order_email" => "customer@biblys.fr"]);
        $this->assertInstanceOf(
            "Symfony\Component\HttpFoundation\RedirectResponse",
            $response,
            "it should redirect after order validation"
        );
        $this->assertEquals(
            "/order/" . $order->get("url") . "?created=1",
            $response->headers->get("Location"),
            "it should redirect to the correct url"
        );
        $this->assertEquals(
            "colissimo",
            $order->get("shipping_mode"),
            "it should set order's shipping mode"
        );
        $this->assertEquals(
            16,
            strlen($order->get("url")),
            "it should set order's slug"
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidatingAnOrderWithoutShipping()
    {
        // given
        $controller = require __DIR__ . "/../../../../controllers/common/php/order_delivery.php";

        $site = ModelFactory::createSite();
        $siteManager = new SiteManager();
        $GLOBALS["LEGACY_CURRENT_SITE"] = $siteManager->getById($site->getId());
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle(typeId: ArticleType::EBOOK);
        ModelFactory::createStockItem(article: $article, cart: $cart);
        $country = ModelFactory::createCountry();

        $_POST["order_email"] = "e-customer@biblys.fr";
        $_POST["order_firstname"] = "Barnabé";
        $_POST["order_lastname"] = "Famagouste";

        $queryParamsService = Mockery::mock(QueryParamsService::class);
        $queryParamsService->shouldReceive("parse");
        $queryParamsService->shouldReceive("getInteger")->with("country_id")
            ->andReturn($country->getId());
        $queryParamsService->shouldReceive("getInteger")->with("shipping_id")
            ->andReturn(0);

        $request = new Request();
        $request->setMethod("POST");
        $request->headers->set("X-HTTP-METHOD-OVERRIDE", "POST");
        $request->query->set("page", "order_delivery");
        $request->request->set("order_firstname", "Barnabé");
        $request->request->set("order_lastname", "Famagouste");
        $request->request->set("order_address1", "123 rue des Peupliers");
        $request->request->set("order_postalcode", "69009");
        $request->request->set("order_city", "Lyon");
        $request->request->set("order_email", "e-customer@biblys.fr");
        $request->request->set("country_id", $country->getId());
        $request->request->set("cgv_checkbox", 1);
        $request->request->set("downloadable_articles_checkbox", "1");

        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")->andReturn(true);

        $urlGenerator = $this->createMock(UrlGenerator::class);

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("hasOptionEnabled")->andReturn(false);

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("getCart")->andReturn($cart);
        $currentUser->shouldReceive("isAuthenticated")->andReturn(false);

        $config = new Config();

        // when
        $response = $controller($request, $currentSite, $urlGenerator, $currentUser, $mailer, $queryParamsService, $config, new MailingListService($config));

        // then
        $om = new OrderManager();
        $order = $om->get(["order_email" => "e-customer@biblys.fr"]);
        $this->assertInstanceOf(
            "Symfony\Component\HttpFoundation\RedirectResponse",
            $response,
            "it should redirect after order validation"
        );
        $this->assertEquals(
            "/order/" . $order->get("url") . "?created=1",
            $response->headers->get("Location"),
            "it should redirect to the correct url"
        );
        $this->assertEquals(
            null,
            $order->get("shipping_mode"),
            "it should set order's shipping mode"
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidatingAnOrderWithoutShippingFeeWhenOneIsRequiredRedirectsToCart()
    {
        // given
        $controller = require __DIR__ . "/../../../../controllers/common/php/order_delivery.php";

        $site = ModelFactory::createSite();
        $siteManager = new SiteManager();
        $GLOBALS["LEGACY_CURRENT_SITE"] = $siteManager->getById($site->getId());
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle();
        ModelFactory::createStockItem(article: $article, cart: $cart);
        $country = ModelFactory::createCountry();

        $_POST["order_email"] = "e-customer@biblys.fr";
        $_POST["order_firstname"] = "Barnabé";
        $_POST["order_lastname"] = "Famagouste";

        $queryParamsService = Mockery::mock(QueryParamsService::class);
        $queryParamsService->shouldReceive("parse");
        $queryParamsService->shouldReceive("getInteger")->with("country_id")
            ->andReturn($country->getId());
        $queryParamsService->shouldReceive("getInteger")->with("shipping_id")
            ->andReturn(0);

        $request = new Request();
        $request->setMethod("POST");
        $request->headers->set("X-HTTP-METHOD-OVERRIDE", "POST");
        $request->query->set("page", "order_delivery");
        $request->request->set("order_firstname", "Barnabé");
        $request->request->set("order_lastname", "Famagouste");
        $request->request->set("order_address1", "123 rue des Peupliers");
        $request->request->set("order_postalcode", "69009");
        $request->request->set("order_city", "Lyon");
        $request->request->set("order_email", "e-customer@biblys.fr");
        $request->request->set("country_id", $country->getId());
        $request->request->set("cgv_checkbox", 1);
        $request->request->set("downloadable_articles_checkbox", "1");

        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")->andReturn(true);

        $urlGenerator = $this->createMock(UrlGenerator::class);

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        
        $currentSite->shouldReceive("hasOptionEnabled")->andReturn(false);

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("getCart")->andReturn($cart);
        $currentUser->shouldReceive("isAuthenticated")->andReturn(false);

        $config = new Config();

        // when
        $response = $controller($request, $currentSite, $urlGenerator, $currentUser, $mailer, $queryParamsService, $config, new MailingListService($config));

        // then
        $this->assertInstanceOf(
            "Symfony\Component\HttpFoundation\RedirectResponse",
            $response,
            "it should redirect after order validation"
        );
        $this->assertEquals(
            "/pages/cart",
            $response->headers->get("Location"),
            "it should redirect to the correct url"
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     * @throws \Exception
     */
    public function testValidatingAnOrderWithAnEmptyCart()
    {
        // given
        $controller = require __DIR__ . "/../../../../controllers/common/php/order_delivery.php";

        $shm = new ShippingManager();
        $shipping = $shm->create();

        $queryParamsService = Mockery::mock(QueryParamsService::class);
        $queryParamsService->shouldReceive("parse");

        $request = new Request();
        $request->setMethod("POST");
        $request->headers->set("X-HTTP-METHOD-OVERRIDE", "POST");
        $request->query->set("page", "order_delivery");
        $request->query->set("country_id", 1);
        $request->query->set("shipping_id", $shipping->get("id"));
        $request->request->set("order_firstname", "Barnabé");
        $request->request->set("order_lastname", "Famagouste");
        $request->request->set("order_address1", "123 rue des Peupliers");
        $request->request->set("order_postalcode", "69009");
        $request->request->set("order_city", "Lyon");
        $request->request->set("order_email", "customer@biblys.fr");
        $request->request->set("country_id", 1);
        $request->request->set("cgv_checkbox", 1);

        $_POST["order_firstname"] = "Barnabé";
        $_POST["order_lastname"] = "Famagouste";
        $_POST["order_address1"] = "123 rue des Peupliers";
        $_POST["order_postalcode"] = "69009";
        $_POST["order_city"] = "Lyon";
        $_POST["order_email"] = "customer@biblys.fr";
        $_POST["country_id"] = 1;
        $_POST["cgv_checkbox"] = 1;

        $mailer = Mockery::mock(Mailer::class);
        $urlGenerator = $this->createMock(UrlGenerator::class);

        $site = ModelFactory::createSite();
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        
        $cart = ModelFactory::createCart();
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("getCart")->andReturn($cart);
        $currentUser->shouldReceive("isAuthenticated")->andReturn(false);

        $config = new Config();

        // when
        $response = $controller($request, $currentSite, $urlGenerator, $currentUser, $mailer, $queryParamsService, $config, new MailingListService($config));

        // then
        $this->assertEquals(200, $response->getStatusCode(), "it should answer with http status 200");
        $this->assertStringContainsString(
            "Votre panier est vide",
            $response->getContent(),
            "it should contain an error message"
        );

        // cleanup
        $shm->delete($shipping);
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testSendingOrderConfirmationMail()
    {
        // given
        $controller = require __DIR__ . "/../../../../controllers/common/php/order_delivery.php";

        $site = ModelFactory::createSite();
        $siteManager = new SiteManager();
        $GLOBALS["LEGACY_CURRENT_SITE"] = $siteManager->getById($site->getId());
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle(title: "Livre commandé");
        ModelFactory::createStockItem(article: $article, cart: $cart);
        $country = ModelFactory::createCountry();

        $shipping = ModelFactory::createShippingOption(type: "colissimo");
        $_POST = [
            "order_email" => "customer@biblys.fr",
            "order_firstname" => "Barnabé",
            "order_lastname" => "Famagouste"
        ];

        $queryParamsService = Mockery::mock(QueryParamsService::class);
        $queryParamsService->shouldReceive("parse");
        $queryParamsService->shouldReceive("getInteger")->with("country_id")
            ->andReturn($country->getId());
        $queryParamsService->shouldReceive("getInteger")->with("shipping_id")
            ->andReturn($shipping->getId());

        $request = new Request();
        $request->setMethod("POST");
        $request->headers->set("X-HTTP-METHOD-OVERRIDE", "POST");
        $request->query->set("page", "order_delivery");
        $request->query->set("country_id", $country->getId());
        $request->query->set("shipping_id", $shipping->getId());
        $request->request->set("order_firstname", "Barnabé");
        $request->request->set("order_lastname", "Famagouste");
        $request->request->set("order_address1", "123 rue des Peupliers");
        $request->request->set("order_postalcode", "69009");
        $request->request->set("order_city", "Lyon");
        $request->request->set("order_email", "customer@biblys.fr");
        $request->request->set("country_id", $country->getId());
        $request->request->set("cgv_checkbox", 1);

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("hasOptionEnabled")->andReturn(false);

        $urlGenerator = $this->createMock(UrlGenerator::class);

        $mailer = $this->createMock(Mailer::class);

        $mailer->expects($this->exactly(2))
            ->method('send')
            ->willReturnCallback(function($email, $subject, $body) {
                $this->assertTrue(
                    $email === 'customer@biblys.fr' || $email === 'contact@paronymie.fr',
                    "Email should be either 'customer@biblys.fr' or 'contact@paronymie.fr'"
                );
                $this->assertStringContainsString('Commande n° ', $subject, "Subject should contain 'Commande n° '");
                $this->assertStringContainsString('Livre commandé', $body, "Body should contain 'Livre commandé'");
                return true;
            });

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("getCart")->andReturn($cart);
        $currentUser->shouldReceive("isAuthenticated")->andReturn(false);

        $config = new Config();

        // when
        $response = $controller($request, $currentSite, $urlGenerator, $currentUser, $mailer, $queryParamsService, $config, new MailingListService($config));

        // then
        $this->assertInstanceOf(
            "Symfony\Component\HttpFoundation\RedirectResponse",
            $response,
            "it should redirect after order validation"
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     * @throws \Exception
     */
    public function testOrderIsStillCreatedWhenMailerFails()
    {
        // given
        $controller = require __DIR__ . "/../../../../controllers/common/php/order_delivery.php";

        $site = ModelFactory::createSite();
        $siteManager = new SiteManager();
        $GLOBALS["LEGACY_CURRENT_SITE"] = $siteManager->getById($site->getId());
        $cart = ModelFactory::createCart(count: 1);
        $article = ModelFactory::createArticle(title: "Livre commandé");
        ModelFactory::createStockItem(article: $article, cart: $cart);
        $country = ModelFactory::createCountry();

        $shipping = ModelFactory::createShippingOption(type: "colissimo");
        $_POST = [
            "order_email" => "customer@biblys.fr",
            "order_firstname" => "Barnabé",
            "order_lastname" => "Famagouste"
        ];

        $queryParamsService = Mockery::mock(QueryParamsService::class);
        $queryParamsService->shouldReceive("parse");
        $queryParamsService->shouldReceive("getInteger")->with("country_id")
            ->andReturn($country->getId());
        $queryParamsService->shouldReceive("getInteger")->with("shipping_id")
            ->andReturn($shipping->getId());

        $request = new Request();
        $request->setMethod("POST");
        $request->headers->set("X-HTTP-METHOD-OVERRIDE", "POST");
        $request->query->set("page", "order_delivery");
        $request->query->set("country_id", $country->getId());
        $request->query->set("shipping_id", $shipping->getId());
        $request->request->set("order_firstname", "Barnabé");
        $request->request->set("order_lastname", "Famagouste");
        $request->request->set("order_address1", "123 rue des Peupliers");
        $request->request->set("order_postalcode", "69009");
        $request->request->set("order_city", "Lyon");
        $request->request->set("order_email", "customer@biblys.fr");
        $request->request->set("country_id", $country->getId());
        $request->request->set("cgv_checkbox", 1);

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("hasOptionEnabled")->andReturn(false);

        $urlGenerator = $this->createMock(UrlGenerator::class);

        $mailer = $this->createMock(Mailer::class);
        $mailer->expects($this->once())
            ->method('send')
            ->willThrowException(new UnreachableExternalServiceException("SMTP unreachable"));

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("getCart")->andReturn($cart);
        $currentUser->shouldReceive("isAuthenticated")->andReturn(false);

        $config = new Config();

        // when
        $response = $controller($request, $currentSite, $urlGenerator, $currentUser, $mailer, $queryParamsService, $config, new MailingListService($config));

        // then
        $this->assertInstanceOf(
            "Symfony\Component\HttpFoundation\RedirectResponse",
            $response,
            "it should redirect to the order despite the mail failure"
        );
        $ordersCount = OrderQuery::create()->count();
        $this->assertEquals(1, $ordersCount, "Order should still be created");
        $stockItemInCart = StockQuery::create()->filterByCart($cart)->exists();
        $this->assertFalse($stockItemInCart, "Stock item should have been moved from cart to order");
    }


    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidatingAnOrderUsingBrevoMailingList()
    {
        // given
        $controller = require __DIR__ . "/../../../../controllers/common/php/order_delivery.php";

        $site = ModelFactory::createSite();
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle();
        ModelFactory::createStockItem(article: $article, cart: $cart);
        $shipping = ModelFactory::createShippingOption(type: "colissimo");
        $country = ModelFactory::createCountry();

        $queryParamsService = Mockery::mock(QueryParamsService::class);
        $queryParamsService->shouldReceive("parse");
        $queryParamsService->shouldReceive("getInteger")->with("country_id")
            ->andReturn($country->getId());
        $queryParamsService->shouldReceive("getInteger")->with("shipping_id")
            ->andReturn($shipping->getId());

        $request = new Request();

        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")->andReturn(true);

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("hasOptionEnabled")->andReturn(false);
        $urlGenerator = $this->createMock(UrlGenerator::class);

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("getCart")->andReturn($cart);
        $currentUser->shouldReceive("isAuthenticated")->andReturn(false);
        $currentUser->shouldReceive("getUser")->andReturn(null);

        $config = new Config();
        $config->set("mailing", ["service" => "brevo", "api_key" => "api_key"]);

        // when
        $response = $controller($request, $currentSite, $urlGenerator, $currentUser, $mailer, $queryParamsService, $config, new MailingListService($config));

        // then
        $this->assertEquals(200, $response->getStatusCode(), "it should answer with http status 200");
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testDisplayingDeliveryPageWhenMailingListFails()
    {
        // given
        $sentry = SentrySpy::install();
        $controller = require __DIR__ . "/../../../../controllers/common/php/order_delivery.php";

        $site = ModelFactory::createSite();
        $user = ModelFactory::createUser(email: "customer@biblys.fr");
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle();
        ModelFactory::createStockItem(article: $article, cart: $cart);
        $shipping = ModelFactory::createShippingOption(type: "colissimo");
        $country = ModelFactory::createCountry();

        $queryParamsService = Mockery::mock(QueryParamsService::class);
        $queryParamsService->shouldReceive("parse");
        $queryParamsService->shouldReceive("getInteger")->with("country_id")
            ->andReturn($country->getId());
        $queryParamsService->shouldReceive("getInteger")->with("shipping_id")
            ->andReturn($shipping->getId());

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->with("newsletter")->andReturn("1");
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("hasOptionEnabled")->andReturn(false);

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("getCart")->andReturn($cart);
        $currentUser->shouldReceive("isAuthenticated")->andReturn(true);
        $currentUser->shouldReceive("getUser")->andReturn($user);

        $mailingList = $this->createMock(MailingListInterface::class);
        $mailingList
            ->method("hasContact")
            ->willThrowException(new BrevoApiException("Unauthorized", 401, null));
        $mailingListService = $this->createMock(MailingListService::class);
        $mailingListService->method("isConfigured")->willReturn(true);
        $mailingListService->method("getMailingList")->willReturn($mailingList);

        // when
        $response = $controller(
            new Request(),
            $currentSite,
            $this->createMock(UrlGenerator::class),
            $currentUser,
            Mockery::mock(Mailer::class),
            $queryParamsService,
            new Config(),
            $mailingListService,
        );

        // then
        $this->assertEquals(200, $response->getStatusCode(), "it should answer with http status 200");
        $this->assertStringContainsString(
            'name="newsletter"',
            $response->getContent(),
            "it should display the newsletter checkbox"
        );
        $this->assertEquals(
            ["Unauthorized"],
            $sentry->getReportedExceptionMessages(),
            "it should report the mailing list error to Sentry"
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidatingAnOrderWhenSubscribingToMailingListFails()
    {
        // given
        $sentry = SentrySpy::install();
        $controller = require __DIR__ . "/../../../../controllers/common/php/order_delivery.php";

        $site = ModelFactory::createSite();
        $siteManager = new SiteManager();
        $GLOBALS["LEGACY_CURRENT_SITE"] = $siteManager->getById($site->getId());
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle();
        ModelFactory::createStockItem(article: $article, cart: $cart);
        $shipping = ModelFactory::createShippingOption(type: "colissimo");
        $_POST["order_email"] = "subscriber@biblys.fr";
        $country = ModelFactory::createCountry();

        $queryParamsService = Mockery::mock(QueryParamsService::class);
        $queryParamsService->shouldReceive("parse");
        $queryParamsService->shouldReceive("getInteger")->with("country_id")
            ->andReturn($country->getId());
        $queryParamsService->shouldReceive("getInteger")->with("shipping_id")
            ->andReturn($shipping->getId());

        $request = new Request();
        $request->setMethod("POST");
        $request->headers->set("X-HTTP-METHOD-OVERRIDE", "POST");
        $request->query->set("page", "order_delivery");
        $request->request->set("order_firstname", "Barnabé");
        $request->request->set("order_lastname", "Famagouste");
        $request->request->set("order_address1", "123 rue des Peupliers");
        $request->request->set("order_postalcode", "69009");
        $request->request->set("order_city", "Lyon");
        $request->request->set("order_email", "subscriber@biblys.fr");
        $request->request->set("country_id", 1);
        $request->request->set("cgv_checkbox", 1);
        $request->request->set("newsletter", 1);

        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")->andReturn(true);

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("hasOptionEnabled")->andReturn(false);

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("getCart")->andReturn($cart);
        $currentUser->shouldReceive("isAuthenticated")->andReturn(false);
        $currentUser->shouldReceive("getUser")->andReturn(null);

        $mailingList = $this->createMock(MailingListInterface::class);
        $mailingList
            ->method("addContact")
            ->willThrowException(new BrevoApiException("Server error", 500, null));
        $mailingListService = $this->createMock(MailingListService::class);
        $mailingListService->method("isConfigured")->willReturn(true);
        $mailingListService->method("getMailingList")->willReturn($mailingList);

        // when
        $response = $controller(
            $request,
            $currentSite,
            $this->createMock(UrlGenerator::class),
            $currentUser,
            $mailer,
            $queryParamsService,
            new Config(),
            $mailingListService,
        );

        // then
        $order = (new OrderManager())->get(["order_email" => "subscriber@biblys.fr"]);
        $this->assertNotNull($order, "it should create the order");
        $this->assertEquals(
            "/order/" . $order->get("url") . "?created=1",
            $response->headers->get("Location"),
            "it should redirect to the created order"
        );
        $this->assertEquals(
            ["Server error"],
            $sentry->getReportedExceptionMessages(),
            "it should report the mailing list error to Sentry"
        );
    }

    /**
     * @throws PropelException
     */
    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testEscapesSubmittedValuesWhenFormIsDisplayedAgain()
    {
        // given
        $payload = '"></textarea><script>alert(1)</script>';
        $request = new Request();
        $request->setMethod("POST");
        foreach (["firstname", "lastname", "address1", "address2", "postalcode", "email", "phone", "comment"] as $field) {
            $request->request->set("order_$field", "$field$payload");
        }

        // when
        $content = $this->_renderDeliveryPage($request);

        // then
        $this->assertStringNotContainsString($payload, $content);
        $this->assertStringContainsString('value="firstname&quot;&gt;', $content);
        $this->assertStringContainsString('rows=5>comment&quot;&gt;&lt;/textarea&gt;', $content);
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testEscapesPreviousOrderAddress()
    {
        // given
        $payload = '"><script>alert(1)</script>';
        $user = ModelFactory::createUser(email: "reuse@biblys.fr");
        ModelFactory::createOrder(
            user: $user,
            firstName: "firstname$payload",
            lastName: "lastname$payload",
            address1: "address1$payload",
            address2: "Appartement 4<br />",
            postalCode: "33$payload",
            city: "city$payload",
            phone: "phone$payload",
        );

        // when
        $content = $this->_renderDeliveryPage(new Request(), $user);

        // then
        $this->assertStringNotContainsString($payload, $content);
        $this->assertStringContainsString("Appartement 4<br>", $content);
        $this->assertStringContainsString('value="Appartement 4"', $content);
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    private function _renderDeliveryPage(Request $request, ?User $user = null): string
    {
        $controller = require __DIR__ . "/../../../../controllers/common/php/order_delivery.php";

        $site = ModelFactory::createSite();
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle();
        ModelFactory::createStockItem(article: $article, cart: $cart);
        $shipping = ModelFactory::createShippingOption(type: "colissimo");
        $country = ModelFactory::createCountry();

        $queryParamsService = Mockery::mock(QueryParamsService::class);
        $queryParamsService->shouldReceive("parse");
        $queryParamsService->shouldReceive("getInteger")->with("country_id")->andReturn($country->getId());
        $queryParamsService->shouldReceive("getInteger")->with("shipping_id")->andReturn($shipping->getId());
        $queryParamsService->shouldReceive("getInteger")->with("reuse")->andReturn(1);

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("hasOptionEnabled")->andReturn(false);

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("getCart")->andReturn($cart);
        $currentUser->shouldReceive("isAuthenticated")->andReturn($user !== null);
        $currentUser->shouldReceive("getUser")->andReturn($user);

        $mailingListService = $this->createMock(MailingListService::class);

        $response = $controller(
            $request,
            $currentSite,
            $this->createMock(UrlGenerator::class),
            $currentUser,
            Mockery::mock(Mailer::class),
            $queryParamsService,
            new Config(),
            $mailingListService,
        );

        return $response->getContent();
    }

    public function tearDown(): void
    {
        OrderQuery::create()->deleteAll();
        EntityManager::prepareAndExecute("TRUNCATE TABLE `shipping`", []);
    }
}
