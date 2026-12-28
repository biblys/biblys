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
use Biblys\Test\ModelFactory;
use Mockery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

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

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $currentSite->shouldReceive("hasOptionEnabled")->andReturn(false);
        $imagesService = Mockery::mock(ImagesService::class)->shouldIgnoreMissing();
        $_GET = ["article_id" => $article->getId()];
        $controller = require __DIR__ . "/../../../../controllers/common/php/adm_stocks.php";

        // when
        $response = $controller(new Request(), $currentSite, $imagesService);

        // then
        $this->assertStringNotContainsString("<script>alert(1)</script>", $response->getContent());
        $this->assertStringContainsString("&lt;script&gt;alert(1)&lt;/script&gt; Coade", $response->getContent());
    }
}
