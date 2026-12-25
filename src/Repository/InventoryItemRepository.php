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
use Propel\Runtime\ActiveQuery\Criteria;
use Propel\Runtime\Exception\PropelException;

class InventoryItemRepository
{
    /**
     * Returns the lines of an inventory, most recently updated first.
     *
     * @return InventoryItem[]
     * @throws PropelException
     */
    public function findByInventory(Inventory $inventory, ?int $limit = null): array
    {
        $query = $this->_queryFor($inventory)->orderByUpdatedAt(Criteria::DESC);

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->find()->getArrayCopy();
    }

    /**
     * Returns the lines where the counted quantity differs from the stock, most recently updated first.
     *
     * @return InventoryItem[]
     * @throws PropelException
     */
    public function findDiscrepanciesByInventory(Inventory $inventory): array
    {
        return $this->_queryFor($inventory)
            ->where("COALESCE(InventoryItem.Quantity, 0) <> COALESCE(InventoryItem.Stock, 0)")
            ->orderByUpdatedAt(Criteria::DESC)
            ->find()
            ->getArrayCopy();
    }

    /**
     * @throws PropelException
     */
    public function findByInventoryAndId(Inventory $inventory, int $id): ?InventoryItem
    {
        return $this->_queryFor($inventory)->filterById($id)->findOne();
    }

    /**
     * Returns the inventory line for this EAN, or a new unsaved one.
     *
     * @throws PropelException
     */
    public function findByEanOrInstantiate(Inventory $inventory, string $ean): InventoryItem
    {
        return $this->_queryFor($inventory)->filterByEan($ean)->findOneOrCreate();
    }

    /**
     * @throws PropelException
     */
    public function save(InventoryItem $item): void
    {
        $item->save();
    }

    /**
     * @throws PropelException
     */
    public function delete(InventoryItem $item): void
    {
        $item->delete();
    }

    /**
     * Sets all stocks back to zero and deletes the lines where no copy was counted.
     *
     * @throws PropelException
     */
    public function resetStocks(Inventory $inventory): void
    {
        $this->_queryFor($inventory)->update(["Stock" => 0]);
        $this->_queryFor($inventory)
            ->filterByQuantity(0)
            ->_or()
            ->filterByQuantity(null, Criteria::ISNULL)
            ->delete();
    }

    private function _queryFor(Inventory $inventory): InventoryItemQuery
    {
        return InventoryItemQuery::create()->filterByInventoryId($inventory->getId());
    }
}
