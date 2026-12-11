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


use DansMaCulotte\MondialRelay\DeliveryChoice;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . "/../setUp.php";

class MondialRelayTest extends TestCase
{
    public function testSearchingPickupPointsWithoutResult()
    {
        // given
        $deliveryChoice = new DeliveryChoice(["site_id" => "id", "site_key" => "key"]);
        $deliveryChoice->soapClient = new class {
            public function WSI4_PointRelais_Recherche(array $params): object
            {
                return (object) ["WSI4_PointRelais_RechercheResult" => (object) ["STAT" => "0"]];
            }
        };

        // when
        $pickupPoints = $deliveryChoice->findPickupPoints(country: "FR", zipCode: "99999");

        // then
        $this->assertSame([], $pickupPoints);
    }
}
