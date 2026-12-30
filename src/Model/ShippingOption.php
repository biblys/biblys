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


namespace Model;

use Biblys\Exception\CannotDeleteShippingFeeUsedByOrders;
use DateTime;
use Model\Base\ShippingOption as BaseShippingOption;
use Propel\Runtime\Connection\ConnectionInterface;
use Propel\Runtime\Exception\PropelException;

/**
 * Skeleton subclass for representing a row from the 'shipping' table.
 *
 *
 *
 * You should add additional methods to this class to meet the
 * application requirements.  This class will only be generated as
 * long as it does not already exist in the output directory.
 */
class ShippingOption extends BaseShippingOption
{
    public const PICKUP_TYPE = "magasin";

    /**
     * A missing comment and an empty one are the same: switching from one to
     * the other must not count as a change, which would version the option.
     */
    public function setInfo($newInfo)
    {
        $currentInfo = $this->getInfo();
        $isCurrentInfoEmpty = $currentInfo === null || $currentInfo === "";
        $isNewInfoEmpty = $newInfo === null || $newInfo === "";

        if ($isCurrentInfoEmpty && $isNewInfoEmpty) {
            return $this;
        }

        return parent::setInfo($newInfo);
    }

    public function isCompliantWithFrenchLaw(): bool
    {
        if ($this->getType() === self::PICKUP_TYPE) {
            return true;
        }

        if ($this->getMinAmount() >= 3500) {
            return true;
        }

        if ($this->getFee() >= 300) {
            return true;
        }

        return false;
    }

    public function archive(): void
    {
        $this->setArchivedAt(new DateTime());
    }

    /**
     * @throws PropelException
     */
    public function isArchived(): bool
    {
        return $this->getArchivedAt() !== null;
    }

    /**
     * @throws PropelException
     */
    public function isUsedByOrders(): bool
    {
        return $this->countOrdersWithThisOption() > 0;
    }

    /**
     * @throws CannotDeleteShippingFeeUsedByOrders
     * @throws PropelException
     */
    public function preDelete(?ConnectionInterface $con = null): bool
    {
        $orderCount = $this->countOrdersWithThisOption();

        if ($orderCount > 0) {
            throw new CannotDeleteShippingFeeUsedByOrders(
                "Vous ne pouvez pas supprimer cette option d'expédition car " .
                "elle est utilisée par $orderCount commande(s), " .
                "mais vous pouvez l'archiver."
            );
        }

        return parent::preDelete($con);
    }

    /**
     * @throws PropelException
     */
    private function countOrdersWithThisOption(): int
    {
        return OrderQuery::create()
            ->filterByShippingId($this->getId())
            ->count();
    }
}
