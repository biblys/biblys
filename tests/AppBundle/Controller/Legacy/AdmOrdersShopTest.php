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

use Biblys\Service\QueryParamsService;
use Biblys\Test\ModelFactory;
use Closure;
use DateTime;
use Model\Customer;
use Model\Order;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

require_once __DIR__ . "/../../../setUp.php";

class AdmOrdersShopTest extends TestCase
{
    private static ?Closure $controller = null;

    public function testEscapesCustomerNameInSalesList(): void
    {
        // given
        $customer = ModelFactory::createCustomer(firstName: "<script>alert(1)</script>");
        $this->_createSale($customer);
        // when
        $response = $this->_renderSalesPage(["d" => date("Y-m-d")]);

        // then
        $this->assertStringNotContainsString("<script>alert(1)</script>", $response->getContent());
        $this->assertStringContainsString("&lt;script&gt;alert(1)&lt;/script&gt; Coade</a>", $response->getContent());
    }

    public function testRejectsSqlInPeriodParameters(): void
    {
        // then
        $this->expectException(BadRequestHttpException::class);

        // when
        $this->_renderSalesPage(["d" => "2000-01-01", "time2" => "23:59' OR 1=1 OR '"]);
    }

    public function testRejectsImpossiblePeriodDate(): void
    {
        // then
        $this->expectException(BadRequestHttpException::class);

        // when
        $this->_renderSalesPage(["date1" => "2026-13-45", "date2" => "2026-13-45"]);
    }

    public function testIgnoresUnknownPaymentColumn(): void
    {
        // given
        $order = $this->_createSale();

        // when
        $response = $this->_renderSalesPage(["d" => date("Y-m-d"), "p" => "unknown` != 0 OR `order_id"]);

        // then
        $this->assertStringContainsString("order_{$order->getId()}", $response->getContent());
    }

    private function _createSale(?Customer $customer = null): Order
    {
        $customer ??= ModelFactory::createCustomer();
        $order = ModelFactory::createOrder(customer: $customer, paymentDate: new DateTime());
        $article = ModelFactory::createArticle(collection: ModelFactory::createCollection());
        ModelFactory::createStockItem(article: $article, order: $order, customer: $customer);

        return $order;
    }

    private function _renderSalesPage(array $queryParams): Response
    {
        $request = new Request($queryParams);
        $queryParamsService = new QueryParamsService($request);
        self::$controller ??= require __DIR__ . "/../../../../controllers/common/php/adm_orders_shop.php";

        return (self::$controller)($request, $queryParamsService);
    }
}
