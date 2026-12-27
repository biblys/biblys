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

use Biblys\Service\Mailer;
use Biblys\Test\ModelFactory;
use PHPUnit\Framework\TestCase;
use SiteManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;

require_once __DIR__ . "/../../../setUp.php";

class AdmOrderTest extends TestCase
{
    public function testDisplaysUserAccountLinkedToOrder()
    {
        // given
        $user = ModelFactory::createUser(email: "account@biblys.fr");
        $order = ModelFactory::createOrder(user: $user);

        // when
        $content = $this->_renderOrderPage($order->getId());

        // then
        $this->assertStringContainsString("Utilisateur n°", $content);
        $this->assertStringContainsString('value="' . $user->getId() . '" readonly', $content);
        $this->assertStringContainsString(
            '<a href="/admin/users/' . $user->getId() . '">account@biblys.fr</a>',
            $content,
        );
    }

    public function testDisplaysThatOrderHasNoUserAccount()
    {
        // given
        $order = ModelFactory::createOrder();

        // when
        $content = $this->_renderOrderPage($order->getId());

        // then
        $this->assertStringContainsString("Aucun compte lié", $content);
    }

    public function testDisplaysCustomerFieldsetForUserAccountWithoutCustomer()
    {
        // given
        $user = ModelFactory::createUser(email: "no-customer@biblys.fr");
        $order = ModelFactory::createOrder(user: $user);
        $order->setCustomerId(null);
        $order->save();

        // when
        $content = $this->_renderOrderPage($order->getId());

        // then
        $this->assertStringContainsString("<legend>Client</legend>", $content);
        $this->assertStringContainsString("Associer un client</a>", $content);
        $this->assertStringContainsString("no-customer@biblys.fr</a>", $content);
    }

    public function testDisplaysCustomerFieldsetWithoutCustomerNorUserAccount()
    {
        // given
        $order = ModelFactory::createOrder();
        $order->setCustomerId(null);
        $order->save();

        // when
        $content = $this->_renderOrderPage($order->getId());

        // then
        $this->assertStringContainsString("<legend>Client</legend>", $content);
        $this->assertStringContainsString("Associer un client</a>", $content);
        $this->assertStringContainsString("Aucun compte lié", $content);
    }

    public function testEscapesDeliveryFieldsEnteredByCustomer()
    {
        // given
        $payload = '"><script>alert(1)</script>';
        $order = ModelFactory::createOrder(
            firstName: "firstname$payload",
            lastName: "lastname$payload",
            address1: "address1$payload",
            address2: "address2$payload",
            postalCode: "33$payload",
            city: "city$payload",
            phone: "phone$payload",
            email: "email$payload",
        );

        // when
        $content = $this->_renderOrderPage($order->getId());

        // then
        $this->assertStringNotContainsString($payload, $content);
        $this->assertStringContainsString(
            'value="firstname&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"',
            $content,
        );
    }

    public function testEscapesCustomerNameInCustomerLink()
    {
        // given
        $customer = ModelFactory::createCustomer(firstName: "<script>alert(1)</script>");
        $order = ModelFactory::createOrder(customer: $customer);

        // when
        $content = $this->_renderOrderPage($order->getId());

        // then
        $this->assertStringNotContainsString("<script>alert(1)</script>", $content);
        $this->assertStringContainsString("&lt;script&gt;alert(1)&lt;/script&gt; Coade</a>", $content);
    }

    private function _renderOrderPage(int $orderId): string
    {
        $controller = require __DIR__ . "/../../../../controllers/common/php/adm_order.php";

        $site = ModelFactory::createSite();
        $siteManager = new SiteManager();
        $GLOBALS["LEGACY_CURRENT_SITE"] = $siteManager->getById($site->getId());

        $request = new Request();
        $request->query->set("order_id", $orderId);
        $_SERVER["REQUEST_METHOD"] = "GET";
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $urlGenerator->method("generate")->willReturn("/payments");

        $mailer = $this->createMock(Mailer::class);
        $response = $controller($request, $urlGenerator, $mailer);

        return $response->getContent();
    }
}
