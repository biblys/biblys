<?php /** @noinspection PhpMultipleClassDeclarationsInspection */
/*
 * Copyright (C) 2027 Clément Latzarus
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


namespace AppBundle\Controller;

use Biblys\Exception\UnreachableExternalServiceException;
use Biblys\Service\Cloud\CloudService;
use Biblys\Service\Cloud\CloudSubscription;
use Biblys\Service\Cloud\CloudSubscriptionCalculation;
use Biblys\Service\Cloud\CloudSubscriptionItem;
use Biblys\Service\Cloud\CloudSubscriptionPayment;
use Biblys\Service\Config;
use Biblys\Service\CurrentUser;
use Exception;
use GuzzleHttp\Exception\GuzzleException;
use Mockery;
use PHPUnit\Framework\TestCase;
use Propel\Runtime\Exception\PropelException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;

require_once __DIR__."/../../../tests/setUp.php";

class CloudControllerTest extends TestCase
{
    /**
     * @throws PropelException
     * @throws GuzzleException|\PHPUnit\Framework\MockObject\Exception
     */
    public function testSubscriptionAction() {
        // given
        $controller = new CloudController();
        $config = new Config();
        $config->set("cloud", [
            "public_key" => "PUBLIC",
        ]);
        $cloud = $this->createMock(CloudService::class);
        $cloud->method("refreshSubscription")->willReturn(null);
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn();

        // when
        $response = $controller->subscriptionAction($config, $cloud, $currentUser);

        // then
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            "it should return HTTP 200"
        );
        $this->assertStringContainsString(
            "Abonnement Biblys",
            $response->getContent(),
            "it should display the title"
        );
        $this->assertStringContainsString(
            "Aucun abonnement Biblys en cours",
            $response->getContent(),
            "it should display the invite"
        );
    }

    /**
     * @throws PropelException
     * @throws GuzzleException|\PHPUnit\Framework\MockObject\Exception
     */
    public function testSubscriptionActionWithUnpaidSubscription() {
        // given
        $controller = new CloudController();
        $config = $this->createMock(Config::class);
        $config->method("get")->willReturn(true);
        $cloudSubscription = $this->createMock(CloudSubscription::class);
        $cloudService = $this->createMock(CloudService::class);
        $cloudService->method("refreshSubscription")->willReturn($cloudSubscription);
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn();

        // when
        $response = $controller->subscriptionAction($config, $cloudService, $currentUser);

        // then
        $this->assertEquals(200, $response->getStatusCode(), "returns HTTP 200");
        $this->assertStringContainsString("Votre abonnement a expiré.", $response->getContent(), "displays warning");
    }

    /**
     * @throws GuzzleException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testPortalAction()
    {
        // given
        $request = new Request();
        $request->query->set("return_url", "return-url");
        $controller = new CloudController();
        $cloudService = $this->createMock(CloudService::class);
        $cloudService->method("getPortalUrl")
            ->with("return-url")
            ->willReturn("https://stripe.com/portal?return-url");
        $currentUser = Mockery::mock(CurrentUser::class);
        $currentUser->shouldReceive("authAdmin")->once()->andReturn();
        $urlGenerator = $this->createMock(UrlGenerator::class);

        // when
        $response = $controller->portalAction($request, $cloudService, $currentUser, $urlGenerator);

        // then
        $this->assertEquals(
            302,
            $response->getStatusCode(),
            "it should return HTTP 302"
        );
        $this->assertEquals(
            "https://stripe.com/portal?return-url",
            $response->getTargetUrl(),
            "it should redirect to the stripe portal"
        );
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testSubscriptionActionWithDetails()
    {
        // given
        $subscription = new CloudSubscription(
            status: "active",
            nextPayment: new CloudSubscriptionPayment(amount: 6000, date: "2027-02-01"),
            items: [
                new CloudSubscriptionItem(name: "Abonnement Biblys", amount: 3500, interval: "month"),
                new CloudSubscriptionItem(name: "Option hébergement (50 Go)", amount: 2000, interval: "month"),
                new CloudSubscriptionItem(name: "Option Axys", amount: 500, interval: "month"),
            ],
            calculation: new CloudSubscriptionCalculation(
                effectiveDate: "2027-02-01",
                salesYear: 2026,
                sales: 30000,
                bracket: 3,
                listPrice: 5000,
                appliedPrice: 3500,
                note: "Tarif <b>réduit</b>",
            ),
        );

        // when
        $content = $this->_getSubscriptionPageContent($subscription);

        // then
        $text = $this->_toPlainText($content);
        $this->assertStringContainsString("Prochain prélèvement : 60,00 € le 1er février 2027", $text);
        $this->assertStringContainsString("Abonnement Biblys 35,00 € / mois", $text);
        $this->assertStringContainsString("Option hébergement (50 Go) 20,00 € / mois", $text);
        $this->assertStringContainsString("Option Axys 5,00 € / mois", $text);
        $this->assertStringContainsString("Total 60,00 € / mois", $text);
        $this->assertStringContainsString(
            "En 2026, vos ventes en ligne ont atteint 30 000 € (hors frais de port), ce qui correspond au palier 3 "
            . "de la grille tarifaire, à 50,00 € par mois. "
            . "À partir du 1er février 2027, votre abonnement est fixé à 35,00 € par mois.",
            $text
        );
        $this->assertStringContainsString("https://biblys.org/tarifs/", $content);
        $this->assertStringContainsString("Tarif &lt;b&gt;réduit&lt;/b&gt;", $content);
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testSubscriptionActionWithYearlySubscription()
    {
        // given
        $subscription = new CloudSubscription(status: "active", items: [
            new CloudSubscriptionItem(name: "Abonnement Biblys", amount: 24000, interval: "year"),
        ]);

        // when
        $content = $this->_getSubscriptionPageContent($subscription);

        // then
        $text = $this->_toPlainText($content);
        $this->assertStringContainsString("Total 240,00 € / an", $text);
        $this->assertStringNotContainsString("/ mois", $text);
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testSubscriptionActionWithListPrice()
    {
        // given
        $subscription = new CloudSubscription(
            status: "active",
            calculation: new CloudSubscriptionCalculation(
                effectiveDate: "2027-02-01",
                salesYear: 2026,
                sales: 3000,
                bracket: 1,
                listPrice: 2000,
                appliedPrice: 2000,
            ),
        );

        // when
        $content = $this->_getSubscriptionPageContent($subscription);

        // then
        $text = $this->_toPlainText($content);
        $this->assertStringContainsString(
            "ce qui correspond au palier 1 de la grille tarifaire. "
            . "À partir du 1er février 2027, votre abonnement est fixé à 20,00 € par mois.",
            $text
        );
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testSubscriptionActionWithoutCalculation()
    {
        // given
        $subscription = new CloudSubscription(status: "active");

        // when
        $content = $this->_getSubscriptionPageContent($subscription);

        // then
        $this->assertStringNotContainsString("Comment est calculé", $content);
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testSubscriptionActionWithPastDueSubscription()
    {
        // given
        $subscription = new CloudSubscription(status: "past_due", items: [
            new CloudSubscriptionItem(name: "Abonnement Biblys", amount: 2000, interval: "month"),
        ]);

        // when
        $content = $this->_getSubscriptionPageContent($subscription);

        // then
        $text = $this->_toPlainText($content);
        $this->assertStringContainsString("alert alert-danger", $content);
        $this->assertStringContainsString(
            "Votre abonnement a expiré. Pour le réactiver, vérifiez votre moyen de paiement.",
            $text
        );
        $this->assertStringContainsString("Abonnement Biblys 20,00 € / mois", $text);
        $this->assertStringNotContainsString("Prochain prélèvement", $text);
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testSubscriptionActionWhenCloudIsUnreachable()
    {
        // given
        $controller = new CloudController();
        $config = new Config(["cloud" => ["public_key" => "PUBLIC"]]);
        $cloud = $this->createMock(CloudService::class);
        $cloud->method("refreshSubscription")->willThrowException(new UnreachableExternalServiceException());
        $currentUser = $this->createMock(CurrentUser::class);

        // when
        $response = $controller->subscriptionAction($config, $cloud, $currentUser);

        // then
        $content = $response->getContent();
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertStringContainsString("momentanément indisponibles", $content);
        $this->assertStringNotContainsString("Aucun abonnement", $content);
        $this->assertStringNotContainsString("Gérer mon abonnement", $content);
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testPortalActionWhenCloudIsUnreachable()
    {
        // given
        $controller = new CloudController();
        $request = new Request(query: ["return_url" => "return-url"]);
        $cloud = $this->createMock(CloudService::class);
        $cloud->method("getPortalUrl")->willThrowException(new UnreachableExternalServiceException());
        $currentUser = $this->createMock(CurrentUser::class);
        $urlGenerator = $this->createMock(UrlGenerator::class);
        $urlGenerator->method("generate")->with("main_admin_cloud")->willReturn("/admin/cloud");

        // when
        $response = $controller->portalAction($request, $cloud, $currentUser, $urlGenerator);

        // then
        $this->assertEquals("/admin/cloud", $response->getTargetUrl());
    }

    /**
     * @throws GuzzleException
     * @throws PropelException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    private function _getSubscriptionPageContent(CloudSubscription $subscription): string
    {
        $controller = new CloudController();
        $config = new Config(["cloud" => ["public_key" => "PUBLIC"]]);
        $cloud = $this->createMock(CloudService::class);
        $cloud->method("refreshSubscription")->willReturn($subscription);
        $currentUser = $this->createMock(CurrentUser::class);

        $response = $controller->subscriptionAction($config, $cloud, $currentUser);

        return $response->getContent();
    }

    private function _toPlainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html));

        return preg_replace("/[\s\x{00A0}\x{202F}]+/u", " ", $text);
    }
}
