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


namespace Repository;

use Model\Inventory;
use Model\InventoryQuery;
use PHPUnit\Framework\TestCase;

require_once __DIR__."/../setUp.php";

class InventoryRepositoryTest extends TestCase
{
    public function setUp(): void
    {
        InventoryQuery::create()->deleteAll();
    }

    public function testFindById(): void
    {
        // given
        $inventory = $this->_createInventory();
        $repository = new InventoryRepository();

        // when
        $found = $repository->findById($inventory->getId());

        // then
        $this->assertEquals($inventory->getId(), $found?->getId());
    }

    public function testFindAll(): void
    {
        // given
        $this->_createInventory();
        $this->_createInventory();
        $repository = new InventoryRepository();

        // when
        $inventories = $repository->findAll();

        // then
        $this->assertCount(2, $inventories);
    }

    public function testSave(): void
    {
        // given
        $inventory = new Inventory();
        $inventory->setTitle("Inventaire");
        $repository = new InventoryRepository();

        // when
        $repository->save($inventory);

        // then
        $this->assertEquals(1, InventoryQuery::create()->count());
    }

    private function _createInventory(): Inventory
    {
        $inventory = new Inventory();
        $inventory->setTitle("Inventaire");
        $inventory->save();

        return $inventory;
    }
}
