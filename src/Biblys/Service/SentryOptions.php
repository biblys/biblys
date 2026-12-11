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


namespace Biblys\Service;

class SentryOptions
{
    public static function fromConfig(Config $config, string $serverName): array
    {
        return [
            "dsn" => $config->get("sentry.dsn"),
            "traces_sample_rate" => 1.0,
            "profiles_sample_rate" => 1.0,
            "environment" => $config->get("environment"),
            "server_name" => $serverName,
            "release" => BIBLYS_VERSION,
            "max_value_length" => 1024,
            "data_collection" => [
                "user_info" => false,
                "cookies" => ["mode" => "off"],
                "http_headers" => [
                    "request" => ["mode" => "denyList", "terms" => ["x-forwarded-for", "x-real-ip"]],
                ],
                "http_bodies" => ["incomingRequest"],
                "gen_ai" => ["inputs" => false, "outputs" => false],
                "database_query_data" => false,
                "queues" => false,
            ],
        ];
    }
}
