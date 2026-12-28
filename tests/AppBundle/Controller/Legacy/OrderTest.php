<?php
/*
 * Copyright (C) 2026 Clément Latzarus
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

use Biblys\Legacy\LegacyCodeHelper;
use Biblys\Service\Config;
use Biblys\Service\CurrentSite;
use Biblys\Service\CurrentUser;
use Biblys\Service\Images\ImagesService;
use Biblys\Test\ModelFactory;
use Closure;
use DansMaCulotte\MondialRelay\DeliveryChoice;
use Mockery;
use Model\Site;
use PHPUnit\Framework\TestCase;
use SoapFault;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGenerator;

require_once __DIR__ . "/../../../setUp.php";

class OrderTest extends TestCase
{
    private static ?Closure $controller = null;

    public function testDisplaysOrderWhenMondialRelayIsUnreachable()
    {
        // given
        $deliveryChoice = Mockery::mock(DeliveryChoice::class);
        $deliveryChoice->shouldReceive("findPickupPointByCode")
            ->andThrow(new SoapFault("HTTP", "Error Fetching http headers"));

        $site = ModelFactory::createSite();
        LegacyCodeHelper::setGlobalSite($site);
        $order = ModelFactory::createOrder(slug: "mr-down", mondialRelayPickupPointCode: "012345");
        $order->setShippingMode("mondial-relay");
        $order->save();

        // when
        $response = $this->_renderOrderPage($site, "mr-down", $deliveryChoice);

        // then
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertStringContainsString("momentanément indisponible", $response->getContent());
        $this->assertStringNotContainsString("Error Fetching", $response->getContent());
    }

    public function testEscapesDeliveryFieldsAndCommentEnteredByCustomer()
    {
        // given
        $payload = '"><script>alert(1)</script>';
        $site = ModelFactory::createSite();
        LegacyCodeHelper::setGlobalSite($site);
        $order = ModelFactory::createOrder(
            slug: "xss-delivery",
            firstName: "firstname$payload",
            lastName: "lastname$payload",
            address1: "address1$payload",
            address2: "address2$payload",
            postalCode: "postalcode$payload",
            city: "city$payload",
            phone: "phone$payload",
            email: "email$payload",
        );
        $order->setShippingMode("normal");
        $order->setComment("comment$payload\nsecond line");
        $order->save();

        // when
        $response = $this->_renderOrderPage($site, "xss-delivery");

        // then
        $content = $response->getContent();
        $this->assertStringNotContainsString($payload, $content);
        $this->assertStringContainsString("firstname&quot;&gt;&lt;script&gt;", $content);
        $this->assertStringContainsString("&lt;/script&gt;<br />\nsecond line", $content);
    }

    public function testEscapesPickupPointCodeEnteredByCustomer()
    {
        // given
        $payload = "<svg onload=x()>";
        $deliveryChoice = Mockery::mock(DeliveryChoice::class);
        $deliveryChoice->shouldReceive("findPickupPointByCode")
            ->andThrow(new SoapFault("HTTP", "Error Fetching http headers"));
        $site = ModelFactory::createSite();
        LegacyCodeHelper::setGlobalSite($site);
        $order = ModelFactory::createOrder(slug: "xss-pickup", mondialRelayPickupPointCode: $payload);
        $order->setShippingMode("mondial-relay");
        $order->save();

        // when
        $response = $this->_renderOrderPage($site, "xss-pickup", $deliveryChoice);

        // then
        $this->assertStringNotContainsString($payload, $response->getContent());
        $this->assertStringContainsString("&lt;svg onload=x()&gt;", $response->getContent());
    }

    public function testDisplaysStoredLineBreakTagsInAddressAsSpaces()
    {
        // given
        $site = ModelFactory::createSite();
        LegacyCodeHelper::setGlobalSite($site);
        $order = ModelFactory::createOrder(slug: "stored-br", address2: "Appartement 4<br /><br />");
        $order->setShippingMode("normal");
        $order->save();

        // when
        $response = $this->_renderOrderPage($site, "stored-br");

        // then
        $this->assertStringContainsString("Appartement 4<br />", $response->getContent());
        $this->assertStringNotContainsString("&lt;br", $response->getContent());
    }

    private function _renderOrderPage(Site $site, string $slug, ?DeliveryChoice $deliveryChoice = null): Response
    {
        LegacyCodeHelper::saveRouteParams(["url" => $slug]);

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("isAdmin")->andReturn(true);
        $currentUser->shouldReceive("isAuthenticated")->andReturn(false);
        $config = Mockery::mock(Config::class);
        $config->shouldReceive("isMondialRelayEnabled")->andReturn(true);
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $currentSite->shouldReceive("hasOptionEnabled")->andReturn(false);
        $imagesService = Mockery::mock(ImagesService::class);
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $urlGenerator->method("generate")->willReturn("/pay");
        self::$controller ??= require __DIR__ . "/../../../../controllers/common/php/order.php";

        return (self::$controller)($currentUser, new Request(), $config, $currentSite, $imagesService, $urlGenerator, $deliveryChoice);
    }
}
