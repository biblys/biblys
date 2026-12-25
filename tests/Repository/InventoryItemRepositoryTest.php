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
use Model\InventoryItem;
use Model\InventoryItemQuery;
use PHPUnit\Framework\TestCase;

require_once __DIR__."/../setUp.php";

class InventoryItemRepositoryTest extends TestCase
{
    public function setUp(): void
    {
        InventoryItemQuery::create()->deleteAll();
    }

    public function testFindByInventoryReturnsOnlyItsLines(): void
    {
        // given
        $inventory = $this->_createInventory();
        $otherInventory = $this->_createInventory();
        $this->_createItem($inventory, "9780000000001");
        $this->_createItem($otherInventory, "9780000000002");
        $repository = new InventoryItemRepository();

        // when
        $items = $repository->findByInventory($inventory);

        // then
        $this->assertCount(1, $items);
        $this->assertEquals("9780000000001", $items[0]->getEan());
    }

    public function testFindByInventoryWithLimit(): void
    {
        // given
        $inventory = $this->_createInventory();
        $this->_createItem($inventory, "9780000000001");
        $this->_createItem($inventory, "9780000000002");
        $repository = new InventoryItemRepository();

        // when
        $items = $repository->findByInventory($inventory, limit: 1);

        // then
        $this->assertCount(1, $items);
    }

    public function testFindDiscrepanciesByInventory(): void
    {
        // given
        $inventory = $this->_createInventory();
        $this->_createItem($inventory, "9780000000001", quantity: 2, stock: 2);
        $this->_createItem($inventory, "9780000000002", quantity: 3, stock: 1);
        $this->_createItem($inventory, "9780000000003", quantity: 0, stock: 1);
        $importedOnly = new InventoryItem();
        $importedOnly->setInventoryId($inventory->getId());
        $importedOnly->setEan("9780000000004");
        $importedOnly->setStock(1);
        $importedOnly->save();
        $this->_createItem($this->_createInventory(), "9780000000005", quantity: 1, stock: 0);
        $repository = new InventoryItemRepository();

        // when
        $items = $repository->findDiscrepanciesByInventory($inventory);

        // then
        $eans = array_map(fn(InventoryItem $item) => $item->getEan(), $items);
        $this->assertEqualsCanonicalizing(["9780000000002", "9780000000003", "9780000000004"], $eans);
    }

    public function testFindByInventoryAndIdIgnoresOtherInventories(): void
    {
        // given
        $inventory = $this->_createInventory();
        $item = $this->_createItem($this->_createInventory(), "9780000000001");
        $repository = new InventoryItemRepository();

        // when
        $found = $repository->findByInventoryAndId($inventory, $item->getId());

        // then
        $this->assertNull($found);
    }

    public function testFindByEanOrInstantiateReturnsExistingLine(): void
    {
        // given
        $inventory = $this->_createInventory();
        $item = $this->_createItem($inventory, "9780000000001");
        $repository = new InventoryItemRepository();

        // when
        $found = $repository->findByEanOrInstantiate($inventory, "9780000000001");

        // then
        $this->assertEquals($item->getId(), $found->getId());
    }

    public function testFindByEanOrInstantiateReturnsUnsavedLine(): void
    {
        // given
        $inventory = $this->_createInventory();
        $repository = new InventoryItemRepository();

        // when
        $item = $repository->findByEanOrInstantiate($inventory, "9780000000001");

        // then
        $this->assertTrue($item->isNew());
        $this->assertEquals($inventory->getId(), $item->getInventoryId());
        $this->assertEquals("9780000000001", $item->getEan());
    }

    public function testSaveDefaultsQuantityAndStockToZero(): void
    {
        // given
        $item = new InventoryItem();
        $item->setInventoryId($this->_createInventory()->getId());
        $item->setEan("9780000000001");
        $repository = new InventoryItemRepository();

        // when
        $repository->save($item);

        // then
        $item->reload();
        $this->assertSame(0, $item->getQuantity());
        $this->assertSame(0, $item->getStock());
    }

    public function testResetStocks(): void
    {
        // given
        $inventory = $this->_createInventory();
        $counted = $this->_createItem($inventory, "9780000000001", quantity: 2, stock: 5);
        $this->_createItem($inventory, "9780000000002", quantity: 0, stock: 5);
        $repository = new InventoryItemRepository();

        // when
        $repository->resetStocks($inventory);

        // then
        $counted->reload();
        $this->assertEquals(0, $counted->getStock());
        $this->assertEquals(1, InventoryItemQuery::create()->count());
    }

    private function _createInventory(): Inventory
    {
        $inventory = new Inventory();
        $inventory->setTitle("Inventaire");
        $inventory->save();

        return $inventory;
    }

    private function _createItem(Inventory $inventory, string $ean, int $quantity = 1, int $stock = 0): InventoryItem
    {
        $item = new InventoryItem();
        $item->setInventoryId($inventory->getId());
        $item->setEan($ean);
        $item->setQuantity($quantity);
        $item->setStock($stock);
        $item->save();

        return $item;
    }
}
