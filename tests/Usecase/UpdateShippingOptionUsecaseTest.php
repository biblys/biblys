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


namespace Usecase;

use Biblys\Test\ModelFactory;
use Model\ShippingOptionQuery;
use PHPUnit\Framework\TestCase;
use Propel\Runtime\Exception\PropelException;

require_once __DIR__ . "/../setUp.php";

class UpdateShippingOptionUsecaseTest extends TestCase
{
    /**
     * @throws PropelException
     */
    protected function setUp(): void
    {
        ShippingOptionQuery::create()->deleteAll();
    }

    /**
     * @throws PropelException
     * @throws BusinessRuleException
     */
    public function testUnusedOptionIsUpdatedInPlace(): void
    {
        // given
        $option = ModelFactory::createShippingOption(fee: 100);
        $option->setFee(200);
        $usecase = new UpdateShippingOptionUsecase();

        // when
        $updatedOption = $usecase->execute($option);

        // then
        $option->reload();
        $this->assertEquals($option->getId(), $updatedOption->getId());
        $this->assertEquals(200, $option->getFee());
        $this->assertFalse($option->isArchived());
    }

    /**
     * @throws PropelException
     * @throws BusinessRuleException
     */
    public function testUnchangedUsedOptionIsNotVersioned(): void
    {
        // given
        $option = ModelFactory::createShippingOption(fee: 100);
        ModelFactory::createOrder(shippingOption: $option);
        $option->setFee(100);
        $usecase = new UpdateShippingOptionUsecase();

        // when
        $updatedOption = $usecase->execute($option);

        // then
        $optionCount = ShippingOptionQuery::create()->count();
        $this->assertEquals($option->getId(), $updatedOption->getId());
        $this->assertFalse($updatedOption->isArchived());
        $this->assertEquals(1, $optionCount);
    }

    /**
     * @throws PropelException
     * @throws BusinessRuleException
     */
    public function testUsedOptionIsArchivedAndReplaced(): void
    {
        // given
        $option = ModelFactory::createShippingOption(fee: 100);
        $order = ModelFactory::createOrder(shippingOption: $option);
        $option->setFee(200);
        $usecase = new UpdateShippingOptionUsecase();

        // when
        $replacement = $usecase->execute($option);

        // then
        $option->reload();
        $order->reload();
        $this->assertNotEquals($option->getId(), $replacement->getId());
        $this->assertEquals(200, $replacement->getFee());
        $this->assertFalse($replacement->isArchived());
        $this->assertEquals(100, $option->getFee());
        $this->assertTrue($option->isArchived());
        $this->assertEquals($option->getId(), $order->getShippingId());
    }

    /**
     * @throws PropelException
     * @throws BusinessRuleException
     */
    public function testReplacementKeepsPropertiesAbsentFromForm(): void
    {
        // given
        $option = ModelFactory::createShippingOption(minWeight: 10);
        $option->setSiteId(2);
        $option->setArticleId(3);
        $option->setCreatedAt("2020-01-01 00:00:00");
        $option->save();
        ModelFactory::createOrder(shippingOption: $option);
        $option->setFee(200);
        $usecase = new UpdateShippingOptionUsecase();

        // when
        $replacement = $usecase->execute($option);

        // then
        $this->assertEquals(2, $replacement->getSiteId());
        $this->assertEquals(3, $replacement->getArticleId());
        $this->assertEquals(10, $replacement->getMinWeight());
        $this->assertGreaterThan("2020-01-01", $replacement->getCreatedAt()->format("Y-m-d"));
    }

    /**
     * @throws PropelException
     */
    public function testArchivedOptionCannotBeUpdated(): void
    {
        // given
        $option = ModelFactory::createShippingOption(isArchived: true);
        $option->setFee(200);
        $usecase = new UpdateShippingOptionUsecase();

        // when
        $exception = null;
        try {
            $usecase->execute($option);
        } catch (BusinessRuleException $caughtException) {
            $exception = $caughtException;
        }

        // then
        $optionCount = ShippingOptionQuery::create()->count();
        $this->assertEquals(
            "Cette option d'expédition a été modifiée entre-temps. Veuillez recharger la page.",
            $exception?->getMessage()
        );
        $this->assertEquals(1, $optionCount);
    }
}
