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
use DateTime;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

require_once __DIR__ . "/../../../setUp.php";

class AdmOrdersShopTest extends TestCase
{
    public function testEscapesCustomerNameInSalesList(): void
    {
        // given
        $customer = ModelFactory::createCustomer(firstName: "<script>alert(1)</script>");
        $order = ModelFactory::createOrder(customer: $customer, paymentDate: new DateTime());
        $article = ModelFactory::createArticle(collection: ModelFactory::createCollection());
        ModelFactory::createStockItem(article: $article, order: $order, customer: $customer);
        $_GET = ["d" => date("Y-m-d")];
        $controller = require __DIR__ . "/../../../../controllers/common/php/adm_orders_shop.php";

        // when
        $response = $controller(new Request());

        // then
        $this->assertStringNotContainsString("<script>alert(1)</script>", $response->getContent());
        $this->assertStringContainsString("&lt;script&gt;alert(1)&lt;/script&gt; Coade</a>", $response->getContent());
    }
}
