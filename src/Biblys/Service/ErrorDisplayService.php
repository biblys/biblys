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

class ErrorDisplayService
{
    private const ENVIRONMENTS_SHOWING_ERRORS = ["dev", "test"];

    public static function configureFor(?string $environment): void
    {
        $showsErrors = in_array($environment, self::ENVIRONMENTS_SHOWING_ERRORS, true);

        // Keep function arguments out of the traces of uncaught exceptions
        ini_set("display_errors", $showsErrors ? "On" : "Off");
        ini_set("zend.exception_ignore_args", $showsErrors ? "Off" : "On");
        error_reporting(E_ALL);
    }
}
