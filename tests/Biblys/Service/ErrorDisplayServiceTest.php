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

namespace Biblys\Service;

use PHPUnit\Framework\TestCase;

class ErrorDisplayServiceTest extends TestCase
{
    private string|false $displayErrors;
    private string|false $ignoreArgs;
    private int $errorReporting;

    protected function setUp(): void
    {
        $this->displayErrors = ini_get("display_errors");
        $this->ignoreArgs = ini_get("zend.exception_ignore_args");
        $this->errorReporting = error_reporting();
    }

    protected function tearDown(): void
    {
        ini_set("display_errors", $this->displayErrors);
        ini_set("zend.exception_ignore_args", $this->ignoreArgs);
        error_reporting($this->errorReporting);
    }

    public function testConfigureForProductionHidesErrorsAndTraceArguments()
    {
        // when
        ErrorDisplayService::configureFor("prod");

        // then
        $this->assertFalse(filter_var(ini_get("display_errors"), FILTER_VALIDATE_BOOLEAN));
        $this->assertTrue(filter_var(ini_get("zend.exception_ignore_args"), FILTER_VALIDATE_BOOLEAN));
    }

    public function testConfigureForReportsAllErrors()
    {
        // given
        error_reporting(E_ERROR);

        // when
        ErrorDisplayService::configureFor("prod");

        // then
        $this->assertEquals(E_ALL, error_reporting());
    }

    public function testConfigureForMissingEnvironmentHidesErrors()
    {
        // when
        ErrorDisplayService::configureFor(null);

        // then
        $this->assertFalse(filter_var(ini_get("display_errors"), FILTER_VALIDATE_BOOLEAN));
    }

    public function testConfigureForDevShowsErrors()
    {
        // when
        ErrorDisplayService::configureFor("dev");

        // then
        $this->assertTrue(filter_var(ini_get("display_errors"), FILTER_VALIDATE_BOOLEAN));
        $this->assertFalse(filter_var(ini_get("zend.exception_ignore_args"), FILTER_VALIDATE_BOOLEAN));
    }
}
