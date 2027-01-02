<?php
/*
 * Copyright (C) 2027 Clément Latzarus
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

class CloudSubscriptionCalculation
{
    public function __construct(
        public readonly string $effectiveDate,
        public readonly int $salesYear,
        public readonly int $sales,
        public readonly int $bracket,
        public readonly int $listPrice,
        public readonly int $appliedPrice,
        public readonly ?string $note = null,
    )
    {
    }

    public static function fromResponse(array $response): self
    {
        return new self(
            effectiveDate: $response["effectiveDate"],
            salesYear: $response["salesYear"],
            sales: $response["sales"],
            bracket: $response["bracket"],
            listPrice: $response["listPrice"],
            appliedPrice: $response["appliedPrice"],
            note: $response["note"] ?? null,
        );
    }
}
