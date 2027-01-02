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


namespace Biblys\Service\Cloud;

use PHPUnit\Framework\TestCase;

class CloudSubscriptionTest extends TestCase
{

    public function testIsActiveForActiveSubscription()
    {
        // given
        $subscription = new CloudSubscription(status: "active");

        // when
        $isActive = $subscription->isActive();

        // then
        $this->assertTrue($isActive);
    }

    public function testIsActiveForFreeTrial()
    {
        // given
        $subscription = new CloudSubscription(status: "trialing");

        // when
        $isActive = $subscription->isActive();

        // then
        $this->assertTrue($isActive);
    }

    public function testIsActiveForUnpaidSubscription()
    {
        // given
        $subscription = new CloudSubscription(status: "unpaid");

        // when
        $isActive = $subscription->isActive();

        // then
        $this->assertFalse($isActive);
    }

    public function testFromResponse()
    {
        // given
        $response = [
            "id" => "sub_1234",
            "status" => "active",
            "nextPayment" => ["amount" => 4000, "date" => "2027-02-01"],
            "items" => [
                ["name" => "Abonnement Biblys", "amount" => 3500, "interval" => "month"],
                ["name" => "Option Axys", "amount" => 500, "interval" => "month"],
            ],
            "calculation" => [
                "effectiveDate" => "2027-02-01",
                "salesYear" => 2026,
                "sales" => 30000,
                "bracket" => 3,
                "listPrice" => 5000,
                "appliedPrice" => 3500,
                "note" => "Tarif réduit",
            ],
        ];

        // when
        $subscription = CloudSubscription::fromResponse($response);

        // then
        $expectedSubscription = new CloudSubscription(
            status: "active",
            nextPayment: new CloudSubscriptionPayment(amount: 4000, date: "2027-02-01"),
            items: [
                new CloudSubscriptionItem(name: "Abonnement Biblys", amount: 3500, interval: "month"),
                new CloudSubscriptionItem(name: "Option Axys", amount: 500, interval: "month"),
            ],
            calculation: new CloudSubscriptionCalculation(
                effectiveDate: "2027-02-01",
                salesYear: 2026,
                sales: 30000,
                bracket: 3,
                listPrice: 5000,
                appliedPrice: 3500,
                note: "Tarif réduit",
            ),
        );
        $this->assertEquals($expectedSubscription, $subscription);
    }

    public function testFromResponseWithStatusOnly()
    {
        // given
        $response = ["id" => "sub_1234", "status" => "active"];

        // when
        $subscription = CloudSubscription::fromResponse($response);

        // then
        $this->assertTrue($subscription->isActive());
        $this->assertNull($subscription->getNextPayment());
        $this->assertSame([], $subscription->getItems());
        $this->assertNull($subscription->getCalculation());
    }

    public function testFromResponseWithoutNote()
    {
        // given
        $response = [
            "id" => "sub_1234",
            "status" => "active",
            "calculation" => [
                "effectiveDate" => "2027-02-01",
                "salesYear" => 2026,
                "sales" => 3000,
                "bracket" => 1,
                "listPrice" => 2000,
                "appliedPrice" => 2000,
            ],
        ];

        // when
        $subscription = CloudSubscription::fromResponse($response);

        // then
        $calculation = $subscription->getCalculation();
        $this->assertNull($calculation->note);
    }

    public function testGetTotalAmount()
    {
        // given
        $subscription = new CloudSubscription(status: "active", items: [
            new CloudSubscriptionItem(name: "Abonnement Biblys", amount: 3500, interval: "month"),
            new CloudSubscriptionItem(name: "Option hébergement", amount: 2000, interval: "month"),
            new CloudSubscriptionItem(name: "Option Axys", amount: 500, interval: "month"),
        ]);

        // when
        $totalAmount = $subscription->getTotalAmount();

        // then
        $this->assertSame(6000, $totalAmount);
    }
}
