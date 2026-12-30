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
use DateTime;
use Model\ShippingOptionQuery;
use PHPUnit\Framework\TestCase;
use Propel\Runtime\Exception\PropelException;

require_once __DIR__ . "/../setUp.php";

class DeleteShippingOptionUsecaseTest extends TestCase
{
    /**
     * @throws PropelException
     */
    public function testUnusedOptionIsDeleted(): void
    {
        // given
        $option = ModelFactory::createShippingOption();
        $usecase = new DeleteShippingOptionUsecase();

        // when
        $usecase->execute($option);

        // then
        $deletedOption = ShippingOptionQuery::create()->findPk($option->getId());
        $this->assertNull($deletedOption);
    }

    /**
     * @throws PropelException
     */
    public function testUsedOptionIsArchived(): void
    {
        // given
        $option = ModelFactory::createShippingOption();
        ModelFactory::createOrder(shippingOption: $option);
        $usecase = new DeleteShippingOptionUsecase();

        // when
        $usecase->execute($option);

        // then
        $option->reload();
        $this->assertTrue($option->isArchived());
    }

    /**
     * @throws PropelException
     */
    public function testAlreadyArchivedUsedOptionKeepsItsArchiveDate(): void
    {
        // given
        $option = ModelFactory::createShippingOption();
        $option->setArchivedAt(new DateTime("2020-01-01"));
        $option->save();
        ModelFactory::createOrder(shippingOption: $option);
        $usecase = new DeleteShippingOptionUsecase();

        // when
        $usecase->execute($option);

        // then
        $option->reload();
        $this->assertEquals("2020-01-01", $option->getArchivedAt()->format("Y-m-d"));
    }
}
