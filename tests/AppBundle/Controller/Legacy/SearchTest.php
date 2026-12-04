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

use Biblys\Service\CurrentSite;
use Biblys\Service\QueryParamsService;
use Biblys\Test\ModelFactory;
use Model\OptionQuery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

require_once __DIR__ . "/../../../setUp.php";

class SearchTest extends TestCase
{
    protected function tearDown(): void
    {
        OptionQuery::create()->filterByKey("use_legacy_search")->delete();
        unset($GLOBALS["LEGACY_REQUEST"], $_GET["q"]);
    }

    public function testSearchAcceptsPageParameter()
    {
        // given
        $controller = self::loadController();
        $request = new Request(query: ["q" => "Fleuve Noir", "p" => "1"]);
        $currentSite = new CurrentSite(ModelFactory::createSite());

        // when
        $response = $controller($request, $currentSite, new QueryParamsService($request));

        // then
        $this->assertEquals(
            301,
            $response->getStatusCode(),
            "it should not reject the pagination parameter"
        );
    }

    public function testSearchTitleIsEscaped()
    {
        // given
        $controller = self::loadController();
        $request = new Request(query: ["q" => "titre:<i>balise</i>"]);
        $site = ModelFactory::createSite();
        $currentSite = new CurrentSite($site);
        $currentSite->setOption("use_legacy_search", "1");
        $GLOBALS["LEGACY_REQUEST"] = $request;
        $_GET["q"] = $request->query->get("q");

        // when
        $response = $controller($request, $currentSite, new QueryParamsService($request));

        // then
        $this->assertStringNotContainsString("<i>balise</i>", $response->getContent());
        $this->assertStringContainsString("&lt;i&gt;balise&lt;/i&gt;", $response->getContent());
        $this->assertStringContainsString("<i>balise</i>", $request->attributes->get("page_title"));
    }

    private static function loadController(): \Closure
    {
        static $controller = null;

        return $controller ??= require __DIR__ . "/../../../../controllers/common/php/search.php";
    }
}
