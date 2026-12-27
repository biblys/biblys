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

use Biblys\Test\ModelFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

require_once __DIR__ . "/../../../setUp.php";

class AdmCustomerTest extends TestCase
{
    public function testEscapesCustomerFields(): void
    {
        // given
        $payload = '"><script>alert(1)</script>';
        $customer = ModelFactory::createCustomer(
            firstName: "firstname$payload",
            lastName: "lastname$payload",
            email: "email$payload",
        );
        $customer->setPhone('"><b>phone</b>');
        $customer->save();

        // when
        $response = $this->_renderCustomerPage($customer->getId());

        // then
        $this->assertStringNotContainsString($payload, $response->getContent());
        $this->assertStringNotContainsString("<b>phone</b>", $response->getContent());
        $this->assertStringContainsString('value="lastname&quot;&gt;&lt;script&gt;', $response->getContent());
    }

    private function _renderCustomerPage(int $customerId): Response
    {
        $request = new Request();
        $request->query->set("id", $customerId);

        return require __DIR__ . "/../../../../controllers/common/php/adm_customer.php";
    }
}
