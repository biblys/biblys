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

use Biblys\Test\ModelFactory;
use Model\ArticleQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

require_once __DIR__ . "/../../../setUp.php";

class ListTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS["LEGACY_REQUEST"]);
    }

    public function testPageSelectorKeepsCurrentQueryParams()
    {
        // given
        ModelFactory::createSiteOption("articles_per_page", "1");
        for ($i = 1; $i <= 11; $i++) {
            ModelFactory::createArticle(
                title: "Article $i",
                ean: "978123456789$i",
                url: "author/article-$i",
            );
        }
        $query = ["o" => "article_title_alphabetic", "p" => "3", "s" => "1", "_FORMAT" => "html"];
        $GLOBALS["LEGACY_REQUEST"] = new Request(query: $query);

        $_REQ = "";

        // when
        $content = require __DIR__ . "/../../../../controllers/common/php/_list.php";

        // then
        $this->assertStringContainsString(
            '<input type="hidden" name="o" value="article_title_alphabetic">',
            $content,
            "it should keep the sort order in the page selector form"
        );
        $this->assertStringNotContainsString(
            '<input type="hidden" name="p"',
            $content,
            "it should not duplicate the page parameter"
        );
        $this->assertStringNotContainsString(
            '<input type="hidden" name="_FORMAT"',
            $content,
            "it should not keep the format parameter"
        );
    }

    public function testListExposesNoSortOrFilterUrl()
    {
        // given
        $GLOBALS["LEGACY_REQUEST"] = new Request(query: ["q" => "Fleuve Noir"]);
        $_REQ = null;
        $terms = null;

        // when
        $content = require __DIR__ . "/../../../../controllers/common/php/_list.php";

        // then
        $this->assertDoesNotMatchRegularExpression(
            '/(href|action)="[^"]*[?;&](q|o|d)=/',
            $content,
            "it should not expose sort or filter urls that robots could crawl"
        );
    }

    public function testListSortOptionsCarryTheirParameters()
    {
        // given
        $GLOBALS["LEGACY_REQUEST"] = new Request(query: ["q" => "Introuvable"]);
        $_REQ = null;
        $terms = null;

        // when
        $content = require __DIR__ . "/../../../../controllers/common/php/_list.php";

        // then
        $this->assertStringContainsString(
            'data-o="article_title_alphabetic" data-d="0"',
            $content,
            "it should carry the sort order of each option"
        );
    }

    public function testListFilterOptionsKeepSearchTerms()
    {
        // given
        $GLOBALS["LEGACY_REQUEST"] = new Request(query: ["q" => "Fleuve etat:neuf"]);
        $_REQ = null;
        $terms = null;

        // when
        $content = require __DIR__ . "/../../../../controllers/common/php/_list.php";

        // then
        $this->assertStringContainsString(
            'data-q="Fleuve etat:occasion"',
            $content,
            "it should replace the condition filter and keep the search terms"
        );
        $this->assertStringContainsString(
            'data-q="Fleuve" data-color="black"',
            $content,
            "it should remove the condition filter for all books"
        );
    }

    #[DataProvider("paramsThatMustBeStringsProvider")]
    public function testListRejectsParamGivenAsArray(string $paramName)
    {
        // given
        $query = [$paramName => ["../?", "../%3f"]];
        $GLOBALS["LEGACY_REQUEST"] = new Request(query: $query);

        // then
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage("Parameter '$paramName' must be a string");

        // when
        require __DIR__ . "/../../../../controllers/common/php/_list.php";
    }

    public static function paramsThatMustBeStringsProvider(): array
    {
        return [["q"], ["o"], ["d"], ["p"]];
    }

    public static function searchPrefixProvider(): array
    {
        return [
            "titre" => ["titre:"],
            "auteur" => ["auteur:"],
            "collection" => ["collection:"],
            "éditeur" => ["éditeur:"],
            "mots-clés" => [""],
        ];
    }

    #[DataProvider("searchPrefixProvider")]
    public function testSearchTermIsNotInterpretedAsSql(string $prefix)
    {
        // given
        ArticleQuery::create()->deleteAll();
        $articleThatShouldNotAppear = ModelFactory::createArticle(
            title: "Hors recherche",
            ean: "9781000000001",
            url: "auteur/hors-recherche",
        );
        $GLOBALS["LEGACY_REQUEST"] = new Request(query: ["q" => $prefix."introuvable%'+OR+'1%'='1"]);
        $_REQ = null;
        $terms = null;
        $filters = null;

        // when
        $content = require __DIR__ . "/../../../../controllers/common/php/_list.php";

        // then
        $this->assertStringNotContainsString($articleThatShouldNotAppear->getUrl(), $content);
    }

    public function testSearchByTitleAcceptsAnApostrophe()
    {
        // given
        ModelFactory::createArticle(
            title: "L'Apostrophe",
            ean: "9781000000002",
            url: "auteur/l-apostrophe",
        );
        $GLOBALS["LEGACY_REQUEST"] = new Request(query: ["q" => "titre:L'Apostrophe"]);
        $_REQ = null;
        $terms = null;
        $filters = null;

        // when
        $content = require __DIR__ . "/../../../../controllers/common/php/_list.php";

        // then
        $this->assertStringContainsString("auteur/l-apostrophe", $content);
    }

    public function testBookTitleIsEscapedInWishAndAlertButtons()
    {
        // given
        ArticleQuery::create()->deleteAll();
        ModelFactory::createArticle(
            title: 'Le "Fleuve" <b>Noir</b>',
            ean: "9781000000003",
            url: "auteur/le-fleuve-noir",
        );
        $GLOBALS["LEGACY_REQUEST"] = new Request(query: ["q" => "Fleuve"]);
        $_REQ = null;
        $terms = null;
        $filters = null;

        // when
        $content = require __DIR__ . "/../../../../controllers/common/php/_list.php";

        // then
        $escapedTitle = "Le &amp;quot;Fleuve&amp;quot; &amp;lt;b&amp;gt;Noir&amp;lt;/b&amp;gt;";
        $this->assertStringContainsString(
            'title="Ajouter &lt;em&gt;'.$escapedTitle.'&lt;/em&gt; à vos envies"',
            $content,
            "it should escape the title in the wish button tooltip"
        );
        $this->assertStringContainsString(
            'title="Créer une alerte pour &lt;em&gt;'.$escapedTitle.'&lt;/em&gt;"',
            $content,
            "it should escape the title in the alert button tooltip"
        );
    }
}
