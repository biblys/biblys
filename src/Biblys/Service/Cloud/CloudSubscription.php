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


namespace Biblys\Service\Cloud;

class CloudSubscription
{
    /**
     * @param CloudSubscriptionItem[] $items
     */
    public function __construct(
        private readonly string                        $status,
        private readonly ?CloudSubscriptionPayment     $nextPayment = null,
        private readonly array                         $items = [],
        private readonly ?CloudSubscriptionCalculation $calculation = null,
    )
    {
    }

    public static function fromResponse(array $response): self
    {
        $nextPayment = isset($response["nextPayment"])
            ? CloudSubscriptionPayment::fromResponse($response["nextPayment"])
            : null;
        $items = array_map(
            fn(array $item) => CloudSubscriptionItem::fromResponse($item),
            $response["items"] ?? [],
        );
        $calculation = isset($response["calculation"])
            ? CloudSubscriptionCalculation::fromResponse($response["calculation"])
            : null;

        return new self($response["status"], $nextPayment, $items, $calculation);
    }

    public function isActive(): bool
    {
        return $this->status === "active" || $this->status === "trialing";
    }

    public function getNextPayment(): ?CloudSubscriptionPayment
    {
        return $this->nextPayment;
    }

    /**
     * @return CloudSubscriptionItem[]
     */
    public function getItems(): array
    {
        return $this->items;
    }

    public function getCalculation(): ?CloudSubscriptionCalculation
    {
        return $this->calculation;
    }

    public function getTotalAmount(): int
    {
        $amounts = array_map(fn(CloudSubscriptionItem $item) => $item->amount, $this->items);

        return array_sum($amounts);
    }
}
