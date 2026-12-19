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

namespace AppBundle\Resources\views;

use Biblys\Test\Helpers;
use Exception;
use PHPUnit\Framework\TestCase;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

require_once __DIR__ . "/../../../setUp.php";

class ErrorTemplatesTest extends TestCase
{
    /**
     * @throws SyntaxError
     * @throws RuntimeError
     * @throws LoaderError
     */
    public function testServerErrorTemplateHidesDetailsByDefault()
    {
        // given
        $templateService = Helpers::getTemplateService();
        $exception = new Exception("Internal detail that should stay hidden");

        // when
        $html = $templateService->render("AppBundle:Error:500.html.twig", [
            "exception" => $exception,
            "exceptionClass" => get_class($exception),
            "showDetails" => false,
        ]);

        // then
        $this->assertStringContainsString("Une erreur est survenue.", $html);
        $this->assertStringNotContainsString("Internal detail that should stay hidden", $html);
        $this->assertStringNotContainsString(__FILE__, $html);
    }

    /**
     * @throws SyntaxError
     * @throws RuntimeError
     * @throws LoaderError
     */
    public function testServerErrorTemplateShowsDetailsWhenAsked()
    {
        // given
        $templateService = Helpers::getTemplateService();
        $exception = new Exception("Something broke");

        // when
        $html = $templateService->render("AppBundle:Error:500.html.twig", [
            "exception" => $exception,
            "exceptionClass" => get_class($exception),
            "showDetails" => true,
        ]);

        // then
        $this->assertStringContainsString("Something broke", $html);
        $this->assertStringContainsString(__FILE__, $html);
    }
}
