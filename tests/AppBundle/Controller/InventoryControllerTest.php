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


namespace AppBundle\Controller;

use Biblys\Service\BodyParamsService;
use Biblys\Service\CurrentSite;
use Biblys\Service\CurrentUser;
use Biblys\Service\QueryParamsService;
use Biblys\Test\Helpers;
use Biblys\Test\ModelFactory;
use DateTime;
use Framework\RouteLoader;
use Mockery;
use Model\ArticleQuery;
use Model\Inventory;
use Model\InventoryItem;
use Model\InventoryItemQuery;
use Model\InventoryQuery;
use Model\StockQuery;
use PHPUnit\Framework\TestCase;
use Propel\Runtime\Exception\PropelException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

require_once __DIR__."/../../setUp.php";

class InventoryControllerTest extends TestCase
{
    /**
     * @throws PropelException
     */
    public function setUp(): void
    {
        InventoryItemQuery::create()->deleteAll();
        InventoryQuery::create()->deleteAll();
        StockQuery::create()->deleteAll();
        ArticleQuery::create()->deleteAll();
    }

    public function testIndexActionListsInventories(): void
    {
        // given
        $this->_createInventory("Inventaire annuel");
        $controller = new InventoryController();
        $templateService = Helpers::getTemplateService();

        // when
        $response = $controller->indexAction($this->_adminUser(), $templateService);

        // then
        $this->assertStringContainsString("Inventaire annuel", $response->getContent());
    }

    public function testIndexActionDisplaysCreationForm(): void
    {
        // given
        $controller = new InventoryController();
        $templateService = Helpers::getTemplateService();

        // when
        $response = $controller->indexAction($this->_adminUser(), $templateService);

        // then
        $this->assertStringContainsString('name="title"', $response->getContent());
    }

    public function testCreateActionCreatesAnInventory(): void
    {
        // given
        $controller = new InventoryController();
        $bodyParams = $this->_titleParams("Inventaire 2026");

        // when
        $response = $controller->createAction(
            $bodyParams, $this->_adminUser(), $this->_urlGenerator()
        );

        // then
        $inventory = InventoryQuery::create()->findOne();
        $this->assertEquals(302, $response->getStatusCode());
        $this->assertEquals("Inventaire 2026", $inventory->getTitle());
    }

    public function testCreateActionAcceptsAccentedTitleOfMaximumLength(): void
    {
        // given
        $title = str_repeat("é", 32);
        $controller = new InventoryController();
        $bodyParams = $this->_titleParams($title);

        // when
        $controller->createAction(
            $bodyParams, $this->_adminUser(), $this->_urlGenerator()
        );

        // then
        $inventory = InventoryQuery::create()->findOne();
        $this->assertEquals($title, $inventory->getTitle());
    }

    public function testCreateActionRejectsBlankTitle(): void
    {
        // given
        $controller = new InventoryController();
        $bodyParams = $this->_titleParams("   ");

        // then
        $this->expectException(BadRequestHttpException::class);

        // when
        $controller->createAction(
            $bodyParams, $this->_adminUser(), $this->_urlGenerator()
        );
    }

    public function testCreateActionRejectsTooLongTitle(): void
    {
        // given
        $controller = new InventoryController();
        $bodyParams = $this->_titleParams(str_repeat("a", 33));

        // then
        $this->expectException(BadRequestHttpException::class);

        // when
        $controller->createAction(
            $bodyParams, $this->_adminUser(), $this->_urlGenerator()
        );
    }

    public function testInventoriesUrlRoutesGetToIndexAction(): void
    {
        // given
        $matcher = new UrlMatcher(RouteLoader::load(), new RequestContext(method: "GET"));

        // when
        $route = $matcher->match("/admin/inventories/");

        // then
        $this->assertEquals("inventory_index", $route["_route"]);
    }

    public function testInventoriesUrlRoutesPostToCreateAction(): void
    {
        // given
        $matcher = new UrlMatcher(RouteLoader::load(), new RequestContext(method: "POST"));

        // when
        $route = $matcher->match("/admin/inventories/");

        // then
        $this->assertEquals("inventory_create", $route["_route"]);
    }

    public function testShowActionListsItems(): void
    {
        // given
        $inventory = $this->_createInventory();
        $this->_createItem($inventory, "9780000000001", quantity: 3);
        $controller = new InventoryController();
        $templateService = Helpers::getTemplateService();

        // when
        $response = $controller->showAction($this->_adminUser(), $templateService, $inventory->getId());

        // then
        $this->assertStringContainsString("9780000000001", $response->getContent());
        $this->assertMatchesRegularExpression("/Qté théorique.*Qté réelle.*Écart/s", $response->getContent());
        $this->assertStringContainsString("+3", $response->getContent());
    }

    public function testShowActionInDiscrepanciesModeListsOnlyDiscrepancies(): void
    {
        // given
        $inventory = $this->_createInventory();
        $this->_createItem($inventory, "9780000000011", quantity: 1, stock: 1);
        $this->_createItem($inventory, "9780000000012", quantity: 2, stock: 1);
        $controller = new InventoryController();
        $templateService = Helpers::getTemplateService();

        // when
        $response = $controller->showAction(
            $this->_adminUser(), $templateService, $inventory->getId(), "discrepancies"
        );

        // then
        $this->assertStringContainsString("9780000000012", $response->getContent());
        $this->assertStringNotContainsString("9780000000011", $response->getContent());
        $this->assertStringContainsString("Afficher les écarts", $response->getContent());
    }

    public function testShowActionRendersManyLinesQuickly(): void
    {
        // given
        $inventory = $this->_createInventory();
        for ($line = 0; $line < 120; $line++) {
            $this->_createItem($inventory, (string) (9780000001000 + $line), quantity: 1);
        }
        $controller = new InventoryController();
        $templateService = Helpers::getTemplateService();
        $start = microtime(true);

        // when
        $controller->showAction($this->_adminUser(), $templateService, $inventory->getId(), "all");

        // then
        $this->assertLessThan(0.6, microtime(true) - $start);
    }

    public function testItemAddActionAddsACopy(): void
    {
        // given
        $inventory = $this->_createInventory();
        $article = ModelFactory::createArticle(ean: "9780000000002");
        ModelFactory::createStockItem(article: $article);
        $this->_createItem($inventory, "9780000000002", quantity: 1);
        $controller = new InventoryController();
        $request = new Request(request: ["ean" => "9780000000002"]);
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->with("active_stock")->andReturn(null);

        // when
        $response = $controller->itemAddAction(
            new BodyParamsService($request), $this->_adminUser(), $this->_urlGenerator(),
            $currentSite, $inventory->getId()
        );

        // then
        $item = InventoryItemQuery::create()->findOneByEan("9780000000002");
        $this->assertEquals(302, $response->getStatusCode());
        $this->assertEquals(2, $item->getQuantity());
        $this->assertEquals(1, $item->getStock());
    }

    public function testItemAddActionRequiresAnEan(): void
    {
        // given
        $inventory = $this->_createInventory();
        $controller = new InventoryController();
        $bodyParams = new BodyParamsService(new Request(request: ["ean" => ""]));

        // then
        $this->expectException(BadRequestHttpException::class);

        // when
        $controller->itemAddAction(
            $bodyParams, $this->_adminUser(), $this->_urlGenerator(),
            Mockery::mock(CurrentSite::class), $inventory->getId()
        );
    }

    public function testImportBatchActionImportsStockAtDate(): void
    {
        // given
        $inventory = $this->_createInventory();
        $article = ModelFactory::createArticle(ean: "9780000000003");
        $stock = ModelFactory::createStockItem(article: $article);
        $stock->setPurchaseDate(new DateTime("2020-01-01"));
        $stock->save();
        $boughtDuringTheDay = ModelFactory::createStockItem(article: $article);
        $boughtDuringTheDay->setPurchaseDate(new DateTime("2021-01-01 10:00:00"));
        $boughtDuringTheDay->save();
        $controller = new InventoryController();
        $request = new Request(query: ["date" => "2021-01-01"]);
        $templateService = Helpers::getTemplateService();

        // when
        $controller->importBatchAction(
            new QueryParamsService($request), $this->_adminUser(), $this->_urlGenerator(),
            $templateService, $inventory->getId()
        );

        // then
        $item = InventoryItemQuery::create()->findOneByEan("9780000000003");
        $this->assertEquals(2, $item->getStock());
    }

    public function testImportFormActionKeepsStocks(): void
    {
        // given
        $inventory = $this->_createInventory();
        $this->_createItem($inventory, "9780000000004", quantity: 0, stock: 5);
        $controller = new InventoryController();
        $templateService = Helpers::getTemplateService();

        // when
        $response = $controller->importFormAction($this->_adminUser(), $templateService, $inventory->getId());

        // then
        $item = InventoryItemQuery::create()->findOneByEan("9780000000004");
        $this->assertStringContainsString("/admin/inventories/{$inventory->getId()}/import/stock", $response->getContent());
        $this->assertStringContainsString("<h1>Import du stock</h1>", $response->getContent());
        $this->assertStringContainsString("Retour à l'inventaire", $response->getContent());
        $today = date("Y-m-d");
        $this->assertStringContainsString("value=\"$today\"", $response->getContent());
        $this->assertStringNotContainsString("Revenir à l'inventaire", $response->getContent());
        $this->assertStringNotContainsString('name="time"', $response->getContent());
        $this->assertEquals(5, $item?->getStock());
    }

    public function testImportBatchActionKeepsParametersInNextStepUrl(): void
    {
        // given
        $inventory = $this->_createInventory();
        $article = ModelFactory::createArticle(ean: "9780000000008");
        $stock = ModelFactory::createStockItem(article: $article);
        $stock->setPurchaseDate(new DateTime("2020-01-01"));
        $stock->save();
        $nextStepUrl = "/admin/inventories/1/import/stock?offset=100&date=2021-01-01";
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $urlGenerator->shouldReceive("generate")->andReturn($nextStepUrl);
        $controller = new InventoryController();
        $queryParams = new QueryParamsService(new Request(query: ["date" => "2021-01-01"]));

        // when
        $response = $controller->importBatchAction(
            $queryParams, $this->_adminUser(), $urlGenerator,
            Helpers::getTemplateService(), $inventory->getId()
        );

        // then
        $expectedScript = "window.location.href = ".json_encode($nextStepUrl).";";
        $this->assertStringContainsString($expectedScript, $response->getContent());
        $this->assertStringContainsString("<h1>Import du stock</h1>", $response->getContent());
        $this->assertStringContainsString("Retour à l'inventaire", $response->getContent());
        $this->assertStringNotContainsString("Revenir à l'inventaire", $response->getContent());
    }

    public function testImportBatchActionShowsBackButtonOnceImported(): void
    {
        // given
        $inventory = $this->_createInventory();
        $controller = new InventoryController();
        $queryParams = new QueryParamsService(new Request(query: ["date" => "2021-01-01"]));

        // when
        $response = $controller->importBatchAction(
            $queryParams, $this->_adminUser(), $this->_urlGenerator(),
            Helpers::getTemplateService(), $inventory->getId()
        );

        // then
        $this->assertStringContainsString("<h1>Import du stock</h1>", $response->getContent());
        $this->assertStringContainsString("Revenir à l'inventaire", $response->getContent());
    }

    public function testImportBatchActionRequiresADate(): void
    {
        // given
        $inventory = $this->_createInventory();
        $controller = new InventoryController();
        $queryParams = new QueryParamsService(new Request());

        // then
        $this->expectException(BadRequestHttpException::class);

        // when
        $controller->importBatchAction(
            $queryParams, $this->_adminUser(), $this->_urlGenerator(),
            Helpers::getTemplateService(), $inventory->getId()
        );
    }

    public function testItemRemoveActionRemovesOneCopy(): void
    {
        // given
        $inventory = $this->_createInventory();
        $item = $this->_createItem($inventory, "9780000000005", quantity: 2);
        $controller = new InventoryController();

        // when
        $controller->itemRemoveAction(
            $this->_adminUser(), $this->_urlGenerator(), $inventory->getId(), $item->getId()
        );

        // then
        $item->reload();
        $this->assertEquals(1, $item->getQuantity());
    }

    public function testItemDeleteActionDeletesTheLine(): void
    {
        // given
        $inventory = $this->_createInventory();
        $item = $this->_createItem($inventory, "9780000000006", quantity: 2);
        $controller = new InventoryController();

        // when
        $controller->itemDeleteAction(
            $this->_adminUser(), $this->_urlGenerator(), $inventory->getId(), $item->getId()
        );

        // then
        $this->assertEquals(0, InventoryItemQuery::create()->count());
    }

    public function testItemDeleteActionRejectsItemOfAnotherInventory(): void
    {
        // given
        $inventory = $this->_createInventory();
        $otherInventory = $this->_createInventory();
        $item = $this->_createItem($otherInventory, "9780000000007", quantity: 1);
        $controller = new InventoryController();

        // then
        $this->expectException(ResourceNotFoundException::class);

        // when
        $controller->itemDeleteAction(
            $this->_adminUser(), $this->_urlGenerator(), $inventory->getId(), $item->getId()
        );
    }

    public function testInventoryUrlRoutesGetToShowAction(): void
    {
        // given
        $matcher = new UrlMatcher(RouteLoader::load(), new RequestContext(method: "GET"));

        // when
        $route = $matcher->match("/admin/inventories/1");

        // then
        $this->assertEquals("inventory_show", $route["_route"]);
    }

    public function testInventoryUrlRoutesPostToItemAddAction(): void
    {
        // given
        $matcher = new UrlMatcher(RouteLoader::load(), new RequestContext(method: "POST"));

        // when
        $route = $matcher->match("/admin/inventories/1");

        // then
        $this->assertEquals("inventory_item_add", $route["_route"]);
    }

    private function _titleParams(string $title): BodyParamsService
    {
        $request = new Request(request: ["title" => $title]);

        return new BodyParamsService($request);
    }

    private function _adminUser(): CurrentUser
    {
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once();

        return $currentUser;
    }

    private function _urlGenerator(): UrlGenerator
    {
        $urlGenerator = Mockery::mock(UrlGenerator::class);
        $urlGenerator->shouldReceive("generate")->andReturn("/admin/inventories/1");

        return $urlGenerator;
    }

    private function _createInventory(string $title = "Inventaire"): Inventory
    {
        $inventory = new Inventory();
        $inventory->setTitle($title);
        $inventory->save();

        return $inventory;
    }

    private function _createItem(Inventory $inventory, string $ean, int $quantity, int $stock = 0): InventoryItem
    {
        $item = new InventoryItem();
        $item->setInventoryId($inventory->getId());
        $item->setEan($ean);
        $item->setQuantity($quantity);
        $item->setStock($stock);
        $item->save();

        return $item;
    }
}
