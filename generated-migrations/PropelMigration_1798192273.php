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


use Propel\Generator\Manager\MigrationManager;

/**
 * Data object containing the SQL and PHP code to migrate the database
 * up to version 1798192273.
 */
class PropelMigration_1798192273
{
    public $comment = 'Inventory lines always have a quantity and a stock: replace NULL with 0.';

    public function preUp(MigrationManager $manager)
    {
    }

    public function postUp(MigrationManager $manager)
    {
    }

    public function preDown(MigrationManager $manager)
    {
    }

    public function postDown(MigrationManager $manager)
    {
    }

    public function getUpSQL(): array
    {
        return [
            'default' => "
UPDATE `inventory_item` SET `ii_quantity` = 0 WHERE `ii_quantity` IS NULL;
UPDATE `inventory_item` SET `ii_stock` = 0 WHERE `ii_stock` IS NULL;

ALTER TABLE `inventory_item`
  MODIFY `ii_quantity` int unsigned NOT NULL DEFAULT 0,
  MODIFY `ii_stock` int unsigned NOT NULL DEFAULT 0;
",
        ];
    }

    public function getDownSQL(): array
    {
        return [
            'default' => "
ALTER TABLE `inventory_item`
  MODIFY `ii_quantity` int unsigned NULL DEFAULT NULL,
  MODIFY `ii_stock` int unsigned NULL DEFAULT NULL;
",
        ];
    }
}
