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


namespace ApiBundle\Controller;

use Biblys\Service\CurrentSite;
use Biblys\Service\CurrentUser;
use Biblys\Test\ModelFactory;
use Biblys\Test\RequestFactory;
use Framework\RouteLoader;
use Exception;
use Mockery;
use Model\ShippingOption;
use Model\ShippingOptionQuery;
use Model\ShippingZoneQuery;
use PHPUnit\Framework\TestCase;
use Propel\Runtime\Exception\PropelException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

require_once __DIR__ . "/../../setUp.php";

class ShippingControllerTest extends TestCase
{

    /**
     * @throws PropelException
     */
    protected function setUp(): void
    {
        ShippingOptionQuery::create()->deleteAll();
        ShippingZoneQuery::create()->deleteAll();
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testIndexAction()
    {
        // given
        $controller = new ShippingController();


        $shippingZone1 = ModelFactory::createShippingZone(name: "Zone 1");
        $shippingZone2 = ModelFactory::createShippingZone(name: "Zone 2");

        $shippingFee1 = new ShippingOption();
        $shippingFee1->setType("Type C");
        $shippingFee1->setShippingZone($shippingZone2);
        $shippingFee1->setFee(100);
        $shippingFee1->save();
        $shippingFee2 = new ShippingOption();
        $shippingFee2->setType("Type B");
        $shippingFee2->setShippingZone($shippingZone2);
        $shippingFee2->setFee(100);
        $shippingFee2->save();
        $shippingFee3 = new ShippingOption();
        $shippingFee3->setType("Type A");
        $shippingFee3->setShippingZone($shippingZone2);
        $shippingFee3->setFee(100);
        $shippingFee3->save();
        $shippingFee4 = new ShippingOption();
        $shippingFee4->setType("Type A");
        $shippingFee4->setShippingZone($shippingZone1);
        $shippingFee4->setFee(100);
        $shippingFee4->save();
        $shippingFee5 = new ShippingOption();
        $shippingFee5->setType("Type A");
        $shippingFee5->setShippingZone($shippingZone1);
        $shippingFee5->setFee(90);
        $shippingFee5->save();
        $archivedShippingFee = new ShippingOption();
        $archivedShippingFee->archive();
        $archivedShippingFee->save();

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn(true);

        // when
        $response = $controller->indexAction($currentUser);

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should respond with http 200"
        );
        $returnedFeeds = json_decode($response->getContent(), true);
        $this->assertCount(5, $returnedFeeds);

        $this->assertEquals("Type A", $returnedFeeds[0]["type"]);
        $this->assertEquals($shippingZone1->getId(), $returnedFeeds[0]["zone_id"]);
        $this->assertEquals($shippingZone1->getName(), $returnedFeeds[0]["zone_name"]);
        $this->assertEquals(90, $returnedFeeds[0]["fee"]);

        $this->assertEquals("Type A", $returnedFeeds[1]["type"]);
        $this->assertEquals($shippingZone1->getId(), $returnedFeeds[1]["zone_id"]);
        $this->assertEquals($shippingZone1->getName(), $returnedFeeds[1]["zone_name"]);
        $this->assertEquals(100, $returnedFeeds[1]["fee"]);

        $this->assertEquals("Type A", $returnedFeeds[2]["type"]);
        $this->assertEquals($shippingZone2->getId(), $returnedFeeds[2]["zone_id"]);
        $this->assertEquals($shippingZone2->getName(), $returnedFeeds[2]["zone_name"]);
        $this->assertEquals(100, $returnedFeeds[2]["fee"]);

        $this->assertEquals("Type B", $returnedFeeds[3]["type"]);
        $this->assertEquals($shippingZone2->getId(), $returnedFeeds[3]["zone_id"]);
        $this->assertEquals($shippingZone2->getName(), $returnedFeeds[3]["zone_name"]);
        $this->assertEquals(100, $returnedFeeds[3]["fee"]);

        $this->assertEquals("Type C", $returnedFeeds[4]["type"]);
        $this->assertEquals($shippingZone2->getId(), $returnedFeeds[4]["zone_id"]);
        $this->assertEquals($shippingZone2->getName(), $returnedFeeds[4]["zone_name"]);
        $this->assertEquals(100, $returnedFeeds[4]["fee"]);
    }

    /**
     * @throws PropelException
     */
    public function testCreateAction()
    {
        // given
        $controller = new ShippingController();

        $shippingZone = ModelFactory::createShippingZone(name: "Zone Outre-Mer 2");

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn(true);

        // when
        $content = '{"id":"","mode":"Colissimo","type":"colissimo","zone_id":"'.$shippingZone->getId().'","max_weight":"21","min_amount":"71","max_amount":"76","max_articles":"90","fee":"57","info":"Expedition sous 72h"}';
        $request = RequestFactory::createAuthRequestForAdminUser($content);
        $response = $controller->createAction($request, $currentUser);

        // then
        $this->assertEquals(
            201,
            $response->getStatusCode(),
            "it should respond with http 201"
        );
        $fee = json_decode($response->getContent(), true);
        $this->assertEquals(57, $fee["fee"]);
        $this->assertEquals("Colissimo", $fee["mode"]);
        $this->assertEquals("colissimo", $fee["type"]);
        $this->assertEquals($shippingZone->getId(), $fee["zone_id"]);
        $this->assertEquals($shippingZone->getName(), $fee["zone_name"]);
        $this->assertEquals(21, $fee["max_weight"]);
        $this->assertEquals(71, $fee["min_amount"]);
        $this->assertEquals(76, $fee["max_amount"]);
        $this->assertEquals(90, $fee["max_articles"]);
        $this->assertEquals("Expedition sous 72h", $fee["info"]);
    }

    /**
     * @throws PropelException
     */
    public function testUpdateAction()
    {
        // given
        $controller = new ShippingController();

        $shippingZone = ModelFactory::createShippingZone(name: "Zone Outre-Mer 2");
        $shippingFee = ModelFactory::createShippingOption();

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn(true);

        // when
        $content = '{"id":"","mode":"Colissimo","type":"colissimo","zone_id":"'.$shippingZone->getId().'","max_weight":"21","min_amount":"71","max_amount":"76","max_articles":"90","fee":"57","info":"Expedition sous 72h"}';
        $request = RequestFactory::createAuthRequestForAdminUser($content);
        $response = $controller->updateAction(
            $request,
            $currentUser,
            $shippingFee->getId()
        );

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should respond with http 200"
        );
        $fee = json_decode($response->getContent(), true);
        $this->assertEquals($shippingFee->getId(), $fee["id"]);
        $this->assertEquals(57, $fee["fee"]);
        $this->assertEquals("Colissimo", $fee["mode"]);
        $this->assertEquals("colissimo", $fee["type"]);
        $this->assertEquals($shippingZone->getId(), $fee["zone_id"]);
        $this->assertEquals($shippingZone->getName(), $fee["zone_name"]);
        $this->assertEquals(21, $fee["max_weight"]);
        $this->assertEquals(71, $fee["min_amount"]);
        $this->assertEquals(76, $fee["max_amount"]);
        $this->assertEquals(90, $fee["max_articles"]);
        $this->assertEquals("Expedition sous 72h", $fee["info"]);
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testArchiveAction(): void
    {
        // given
        $controller = new ShippingController();
        $shippingFee = ModelFactory::createShippingOption();
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn(true);

        // when
        $response = $controller->archiveAction($currentUser, $shippingFee->getId());

        // then
        $this->assertEquals(
            204,
            $response->getStatusCode(),
            "it should respond with http 204"
        );
        $this->assertTrue(
            $shippingFee->isArchived(),
            "it should archive the shipping fee"
        );
    }

    /**
     * @throws PropelException
     */
    public function testDeleteAction()
    {
        // given
        $controller = new ShippingController();
        $shippingFee = ModelFactory::createShippingOption();
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn(true);

        // when
        $response = $controller->deleteAction($currentUser, $shippingFee->getId());

        // then
        $this->assertEquals(
            204,
            $response->getStatusCode(),
            "it should respond with http 204"
        );
    }

    /**
     * @throws PropelException
     */
    public function testUpdateActionReplacesOptionUsedByOrders(): void
    {
        // given
        $controller = new ShippingController();
        $shippingZone = ModelFactory::createShippingZone();
        $shippingFee = ModelFactory::createShippingOption(shippingZone: $shippingZone);
        ModelFactory::createOrder(shippingOption: $shippingFee);
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn(true);
        $content = '{"id":"","mode":"Lettre verte","type":"normal","zone_id":"'.$shippingZone->getId().'","max_weight":"1000","min_amount":"0","max_amount":"2000","max_articles":"10","fee":"200","info":""}';
        $request = RequestFactory::createAuthRequestForAdminUser($content);

        // when
        $response = $controller->updateAction($request, $currentUser, $shippingFee->getId());

        // then
        $fee = json_decode($response->getContent(), true);
        $shippingFee->reload();
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertNotEquals($shippingFee->getId(), $fee["id"]);
        $this->assertEquals(200, $fee["fee"]);
        $this->assertTrue($shippingFee->isArchived());
    }

    /**
     * @throws PropelException
     */
    public function testUpdateActionWithoutChangeKeepsUsedOption(): void
    {
        // given
        $controller = new ShippingController();
        $shippingZone = ModelFactory::createShippingZone();
        $shippingFee = ModelFactory::createShippingOption(info: null, shippingZone: $shippingZone);
        ModelFactory::createOrder(shippingOption: $shippingFee);
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn(true);
        $content = '{"id":"","mode":"Lettre verte","type":"normal","zone_id":"'.$shippingZone->getId().'","max_weight":"1000","min_amount":"0","max_amount":"2000","max_articles":"10","fee":"100","info":""}';
        $request = RequestFactory::createAuthRequestForAdminUser($content);

        // when
        $response = $controller->updateAction($request, $currentUser, $shippingFee->getId());

        // then
        $fee = json_decode($response->getContent(), true);
        $this->assertEquals($shippingFee->getId(), $fee["id"]);
    }

    /**
     * @throws PropelException
     */
    public function testUpdateActionRefusesArchivedOption(): void
    {
        // given
        $controller = new ShippingController();
        $shippingZone = ModelFactory::createShippingZone();
        $shippingFee = ModelFactory::createShippingOption(isArchived: true, shippingZone: $shippingZone);
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn(true);
        $content = '{"id":"","mode":"Colissimo","type":"colissimo","zone_id":"'.$shippingZone->getId().'","max_weight":"21","min_amount":"71","max_amount":"76","max_articles":"90","fee":"57","info":""}';
        $request = RequestFactory::createAuthRequestForAdminUser($content);

        // then
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage("Veuillez recharger la page.");

        // when
        $controller->updateAction($request, $currentUser, $shippingFee->getId());
    }

    /**
     * @throws PropelException
     */
    public function testDeleteActionArchivesOptionUsedByOrders(): void
    {
        // given
        $controller = new ShippingController();
        $shippingFee = ModelFactory::createShippingOption();
        ModelFactory::createOrder(shippingOption: $shippingFee);
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn(true);

        // when
        $response = $controller->deleteAction($currentUser, $shippingFee->getId());

        // then
        $shippingFee->reload();
        $this->assertEquals(204, $response->getStatusCode());
        $this->assertTrue($shippingFee->isArchived());
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testSearch()
    {
        // given
        $site = ModelFactory::createSite();
        $zone = ModelFactory::createShippingZone();
        $shippingFee = ModelFactory::createShippingOption(
            type: "colissimo",
            mode: "Colissimo",
            info: "Expedition sous 72h",
            fee: 560,
            maxWeight: 600,
            maxAmount: 10000,
            maxArticles: 5,
            shippingZone: $zone,
        );
        $country = ModelFactory::createCountry(shippingZone: $zone);
        $controller = new ShippingController();
        $request = new Request();
        $request->query->set("country_id", $country->getId());
        $request->query->set("order_weight", "500");
        $request->query->set("order_amount", "2000");
        $request->query->set("article_count", "2");
        $currentSite = new CurrentSite($site);
        ModelFactory::createSiteOption("shipping_packaging_weight", "100");

        // when
        $response = $controller->search($request, $currentSite);

        // then
        $expectedResponse = [
            [
                "id" => $shippingFee->getId(),
                "mode" => "Colissimo",
                "fee" => 560,
                "type" => "colissimo",
                "info" => "Expedition sous 72h",
            ],
        ];
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should respond with http 200"
        );
        $this->assertEquals(
            json_encode($expectedResponse),
            $response->getContent(),
            "it should return all fees for current site"
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testSearchWithUnknownCountry()
    {
        // then
        $this->expectException("Symfony\Component\HttpFoundation\Exception\BadRequestException");
        $this->expectExceptionMessage("Pays inconnu");

        //given
        $request = new Request();
        $request->query->set("country_id", 99999);
        $site = ModelFactory::createSite();
        $currentSite = new CurrentSite($site);
        $controller = new ShippingController();

        // when
        $controller->search($request, $currentSite);
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testSearchWithBlockedCountry()
    {
        // then
        $this->expectException("Symfony\Component\HttpFoundation\Exception\BadRequestException");
        $this->expectExceptionMessage("Expédition non disponible pour ce pays.");

        // given
        $country = ModelFactory::createCountry();
        $request = new Request();
        $request->query->set("country_id", $country->getId());
        $site = ModelFactory::createSite();
        $currentSite = new CurrentSite($site);
        $currentSite->setOption("countries_blocked_for_shipping", "{$country->getCode()},US,DE");
        $controller = new ShippingController();

        // when
        $controller->search($request, $currentSite);
    }

    /**
     * @throws PropelException
     */
    public function testGetAction()
    {
        // given
        $zone = ModelFactory::createShippingZone(name: "Zone France");
        $country = ModelFactory::createCountry(shippingZone: $zone);
        $shippingOption = ModelFactory::createShippingOption(
            type: "Type C",
            country: $country,
            mode: "Colissimo",
            info: "A shipping fee",
            fee: 90,
            maxWeight: 1,
            minAmount: 2,
            maxAmount: 3,
            maxArticles: 4,
            shippingZone:  $zone,
        );
        $shippingOption->save();
        $controller = new ShippingController();

        // when
        $response = $controller->get($shippingOption->getId());

        // then
        $expectedResponse = [
            "id" => $shippingOption->getId(),
            "mode" => "Colissimo",
            "type" => "Type C",
            "zone_id" => $zone->getId(),
            "zone_name" => "Zone France",
            "max_weight" => 1,
            "min_amount" => 2,
            "max_amount" => 3,
            "max_articles" => 4,
            "fee" => 90,
            "info" => "A shipping fee",
            "is_compliant_with_french_law" => false,
        ];
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should respond with http 200"
        );
        $this->assertEquals(
            json_encode($expectedResponse),
            $response->getContent(),
            "it should return all fees for current site"
        );
    }

    /** Zones */

    /**
     * @throws PropelException
     */
    public function testZonesAction()
    {
        // given
        $controller = new ShippingController();
        $shippingZone1 = ModelFactory::createShippingZone(name: "Zone 1");
        $shippingZone2 = ModelFactory::createShippingZone(name: "Zone 2");

        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn();

        // when
        $response = $controller->zonesAction($currentUser);

        // then
        $this->assertEquals(
            json_encode([
                [
                    "id" => $shippingZone1->getId(),
                    "name" => $shippingZone1->getName(),
                ],
                [
                    "id" => $shippingZone2->getId(),
                    "name" => $shippingZone2->getName(),
                ],
            ]),
            $response->getContent(),
            "returns all shipping zones"
        );
    }

    public function testGetRouteOnlyMatchesNumericIds(): void
    {
        // given
        $matcher = new UrlMatcher(RouteLoader::load(), new RequestContext("", "GET"));

        // when
        $route = $matcher->match("/api/shipping/12");
        $searchRoute = $matcher->match("/api/shipping/search");

        // then
        $this->assertEquals("api_shipping_get", $route["_route"]);
        $this->assertEquals("12", $route["id"]);
        $this->assertEquals("api_shipping_search", $searchRoute["_route"], "should not shadow the search route");

        // then
        $this->expectException(ResourceNotFoundException::class);

        // when
        $matcher->match('/api/shipping/${shippingId}');
    }
}
