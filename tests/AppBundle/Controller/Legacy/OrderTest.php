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
use DansMaCulotte\MondialRelay\DeliveryChoice;
use Mockery;
use PHPUnit\Framework\TestCase;
use SoapFault;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;

require_once __DIR__ . "/../../../setUp.php";

class OrderTest extends TestCase
{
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
        LegacyCodeHelper::saveRouteParams(["url" => "mr-down"]);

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
        $controller = require __DIR__ . "/../../../../controllers/common/php/order.php";

        // when
        $response = $controller($currentUser, new Request(), $config, $currentSite, $imagesService, $urlGenerator, $deliveryChoice);

        // then
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertStringContainsString("momentanément indisponible", $response->getContent());
        $this->assertStringNotContainsString("Error Fetching", $response->getContent());
    }
}
