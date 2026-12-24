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

use Biblys\Exception\UnreachableExternalServiceException;
use Biblys\Service\LoggerService;
use Biblys\Service\Mailer;
use Biblys\Test\ModelFactory;
use Model\OrderQuery;
use Model\PaymentQuery;
use PHPUnit\Framework\TestCase;
use Propel\Runtime\Exception\PropelException;
use Repository\PaymentRepository;

require_once __DIR__ . "/../setUp.php";

class CancelOrderUsecaseTest extends TestCase
{
    /**
     * @throws PropelException
     */
    public function setUp(): void
    {
        OrderQuery::create()->deleteAll();
        PaymentQuery::create()->deleteAll();
    }

    /**
     * @throws PropelException
     */
    public function testThrowsIfOrderHasPayments(): void
    {
        // given
        $order = ModelFactory::createOrder();
        ModelFactory::createPayment(order: $order, amount: 1500);
        $mailer = $this->createMock(Mailer::class);
        $usecase = new CancelOrderUsecase(new PaymentRepository(), $mailer);

        // then
        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage("Effectuez d'abord un remboursement.");

        // when
        $usecase->execute($order->getId());
    }

    /**
     * @throws PropelException
     * @throws BusinessRuleException
     */
    public function testCancelsOrderWhenNoPayments(): void
    {
        // given
        $order = ModelFactory::createOrder();
        $mailer = $this->createMock(Mailer::class);
        $usecase = new CancelOrderUsecase(new PaymentRepository(), $mailer);

        // when
        $usecase->execute($order->getId());

        // then
        $order->reload();
        $this->assertNotNull($order->getCancelDate());
    }

    /**
     * @throws PropelException
     * @throws BusinessRuleException
     */
    public function testCancelsOrderWhenCancellationEmailCannotBeSent(): void
    {
        // given
        $order = ModelFactory::createOrder();
        $mailer = $this->createMock(Mailer::class);
        $mailer->method("send")->willThrowException(
            new UnreachableExternalServiceException("Le service d'envoi d'emails est injoignable.")
        );
        $loggerService = $this->createMock(LoggerService::class);
        $loggerService->expects($this->once())->method("log")->with("errors", "ERROR");
        $usecase = new CancelOrderUsecase(
            paymentRepository: new PaymentRepository(),
            mailer: $mailer,
            loggerService: $loggerService,
        );

        // when
        $usecase->execute($order->getId());

        // then
        $order->reload();
        $this->assertNotNull(
            $order->getCancelDate(),
            "order is cancelled despite the mail failure"
        );
    }
}
