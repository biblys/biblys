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

use Biblys\Service\CurrentSite;
use Biblys\Service\Images\ImagesService;
use Biblys\Service\QueryParamsService;
use Biblys\Test\ModelFactory;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

require_once __DIR__ . "/../../../setUp.php";

class AdmStocksTest extends TestCase
{
    public function testEscapesCustomerNameInStockList(): void
    {
        // given
        ModelFactory::createSite();
        $article = ModelFactory::createArticle();
        $customer = ModelFactory::createCustomer(firstName: "<script>alert(1)</script>");
        ModelFactory::createStockItem(article: $article, customer: $customer);

        // when
        $content = $this->_renderStocksPage(["article_id" => $article->getId()]);

        // then
        $this->assertStringNotContainsString("<script>alert(1)</script>", $content);
        $this->assertStringContainsString("&lt;script&gt;alert(1)&lt;/script&gt; Coade", $content);
    }

    public function testListsStockItemsMatchingTheFilters(): void
    {
        // given
        ModelFactory::createSite();
        $article = ModelFactory::createArticle(title: "Matching article");
        ModelFactory::createStockItem(article: $article, stockage: "Reserve");

        // when
        $content = $this->_renderStocksPage([
            "stock_created" => date("Y-m-d"),
            "stock_stockage" => "Reserv",
            "article_id" => $article->getId(),
            "type_id" => $article->getTypeId(),
            "availability" => "stock",
            "stock_condition" => "new",
            "stock_limit" => "10",
        ]);

        // then
        $this->assertStringContainsString("Matching article", $content);
    }

    #[DataProvider("textFilterProvider")]
    public function testTextFilterValueCannotAlterTheQuery(string $filter): void
    {
        // given
        ModelFactory::createSite();
        $article = ModelFactory::createArticle(title: "Unrelated article");
        ModelFactory::createStockItem(article: $article);

        // when
        $content = $this->_renderStocksPage([$filter => "x%' OR '%'='"]);

        // then
        $this->assertStringNotContainsString("Unrelated article", $content);
    }

    #[DataProvider("textFilterProvider")]
    public function testEscapesTextFilterValues(string $filter): void
    {
        // given
        ModelFactory::createSite();

        // when
        $content = $this->_renderStocksPage([$filter => '"><script>alert(1)</script>']);

        // then
        $this->assertStringNotContainsString("<script>alert(1)</script>", $content);
    }

    public static function textFilterProvider(): array
    {
        return [["stock_invoice"], ["stock_stockage"]];
    }

    #[DataProvider("typedFilterProvider")]
    public function testRejectsInvalidTypedFilterValue(string $filter): void
    {
        // given
        ModelFactory::createSite();

        // then
        $this->expectException(BadRequestHttpException::class);

        // when
        $this->_renderStocksPage([$filter => "0' OR '1'='1"]);
    }

    public static function typedFilterProvider(): array
    {
        return [
            ["stock_created"], ["publisher_id"], ["collection_id"],
            ["article_id"], ["type_id"], ["stock_limit"],
        ];
    }

    public function testEscapesStoredValuesInStockList(): void
    {
        // given
        ModelFactory::createSite();
        $article = ModelFactory::createArticle(title: "<script>alert('title')</script>");
        ModelFactory::createStockItem(
            article: $article,
            condition: "<b>c</b>",
            stockage: "<b>s</b>",
        );

        // when
        $content = $this->_renderStocksPage(["article_id" => $article->getId()]);

        // then
        $this->assertStringNotContainsString("<script>alert(", $content);
        $this->assertStringNotContainsString("<b>c</b>", $content);
        $this->assertStringNotContainsString("<b>s</b>", $content);
    }

    private function _renderStocksPage(array $filters): string
    {
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $currentSite->shouldReceive("hasOptionEnabled")->andReturn(false);
        $imagesService = Mockery::mock(ImagesService::class)->shouldIgnoreMissing();
        $request = new Request(query: $filters);
        $queryParams = new QueryParamsService($request);
        $controller = require __DIR__ . "/../../../../controllers/common/php/adm_stocks.php";

        $response = $controller($request, $currentSite, $imagesService, $queryParams);

        return $response->getContent();
    }
}
