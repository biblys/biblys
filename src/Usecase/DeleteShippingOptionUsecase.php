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

use Model\ShippingOption;
use Propel\Runtime\Exception\PropelException;

class DeleteShippingOptionUsecase
{
    /**
     * Removes an option from sale. An option used by orders is archived
     * instead of deleted, so that past orders keep it.
     *
     * @throws PropelException
     */
    public function execute(ShippingOption $option): void
    {
        if (!$option->isUsedByOrders()) {
            $option->delete();
            return;
        }

        if ($option->isArchived()) {
            return;
        }

        $option->archive();
        $option->save();
    }
}
