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

use DateTime;
use Model\Map\ShippingOptionTableMap;
use Model\ShippingOption;
use Propel\Runtime\Exception\PropelException;
use Propel\Runtime\Propel;

class UpdateShippingOptionUsecase
{
    /**
     * Saves the changes made to an option, without altering past orders:
     * an option used by orders is archived and replaced by a modified copy.
     *
     * @return ShippingOption the option now in force
     *
     * @throws BusinessRuleException
     * @throws PropelException
     */
    public function execute(ShippingOption $option): ShippingOption
    {
        if ($option->isArchived()) {
            throw new BusinessRuleException(
                "Cette option d'expédition a été modifiée entre-temps. Veuillez recharger la page."
            );
        }

        if (!$option->isModified()) {
            return $option;
        }

        if (!$option->isUsedByOrders()) {
            $option->save();
            return $option;
        }

        $replacement = $option->copy();
        $now = new DateTime();
        $replacement->setCreatedAt($now);
        $replacement->setUpdatedAt($now);

        $option->reload();
        $option->archive();

        $connection = Propel::getWriteConnection(ShippingOptionTableMap::DATABASE_NAME);
        $connection->transaction(function () use ($option, $replacement) {
            $replacement->save();
            $option->save();
        });

        return $replacement;
    }
}
