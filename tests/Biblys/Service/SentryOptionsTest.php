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

use PHPUnit\Framework\TestCase;
use Sentry\ClientBuilder;
use Sentry\DataCollection\HttpMessageType;
use Sentry\DataCollection\KeyValueCollectionBehavior;

require_once __DIR__."/../../setUp.php";

class SentryOptionsTest extends TestCase
{
    public function testFromConfigDoesNotCollectPersonalData()
    {
        // given
        $config = new Config(["sentry" => ["dsn" => "https://key@sentry.example.com/1"]]);
        $options = SentryOptions::fromConfig($config, "librairie.example.com");

        // when
        $client = ClientBuilder::create([...$options, "default_integrations" => false])->getClient();

        // then
        $dataCollection = $client->getOptions()->getDataCollection();
        $this->assertFalse($dataCollection->shouldCollectUserInfo());
        $this->assertEquals(KeyValueCollectionBehavior::MODE_OFF, $dataCollection->getCookies()->getMode());
        $this->assertEquals([HttpMessageType::incomingRequest()], $dataCollection->getHttpBodies());
        $this->assertEquals(["inputs" => false, "outputs" => false], $dataCollection->getGenAi());
        $this->assertFalse($dataCollection->shouldCollectDatabaseQueryData());
        $this->assertFalse($dataCollection->shouldCollectQueues());
        $requestHeaders = $dataCollection->getHttpHeaders()["request"];
        $this->assertEquals(["x-forwarded-for", "x-real-ip"], $requestHeaders->getTerms());
        $this->assertEquals(1024, $client->getOptions()->getMaxValueLength());
    }
}
