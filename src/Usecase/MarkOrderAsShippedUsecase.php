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


namespace Usecase;

use Biblys\Exception\InvalidEmailAddressException;
use Biblys\Exception\UnreachableExternalServiceException;
use Biblys\Service\CurrentSite;
use Biblys\Service\LoggerService;
use Biblys\Service\Mailer;
use Biblys\Service\TemplateService;
use DateTime;
use Model\Order;
use Model\ShippingOption;
use Propel\Runtime\Exception\PropelException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

readonly class MarkOrderAsShippedUsecase
{
    public function __construct(
        private CurrentSite     $currentSite,
        private TemplateService $templateService,
        private Mailer          $mailer,
        private LoggerService   $loggerService = new LoggerService(),
    )
    {

    }

    /**
     * @throws PropelException
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function execute(Order $order, ?string $trackingNumber): void
    {
        $order->setShippingDate(new DateTime());
        $order->setTrackNumber($trackingNumber);
        $order->save();

        if (!$order->getShippingOption()) {
            return;
        }

        $mailSubjectSuffix = $this->currentSite->getOption("shipped_mail_subject") ?? "a été expédiée !";
        $mailSubject = "Votre commande $mailSubjectSuffix";
        $mailMessage = $this->currentSite->getOption("shipped_mail_message") ?? "Votre commande n°{$order->getId()} a été expédiée.";

        $isPickup = $order->getShippingOption()->getType() === ShippingOption::PICKUP_TYPE;
        if ($isPickup) {
            $mailSubject = "Votre commande est disponible en magasin !";
            $mailMessage = "Votre commande n°{$order->getId()} est disponible en magasin.";
        }

        $orderUrl = "https://{$this->currentSite->getSite()->getDomain()}/order/{$order->getSlug()}";

        $body = $this->templateService->render(
            "AppBundle:Order:order-shipped-email.html.twig",
            [
                "subject" => $mailSubject,
                "message" => $mailMessage,
                "tracking_link" => $order->getTrackingLink(),
                "display_pickup_notice" => $isPickup,
                "pickup_info" => $order->getShippingOption()->getInfo(),
                "order_url" => $orderUrl,
            ]
        );

        // The order is shipped whether or not the shipping email can be sent
        try {
            $this->mailer->send(
                to: $order->getEmail(),
                subject: $mailSubject,
                body: $body,
            );
        } catch (UnreachableExternalServiceException|InvalidEmailAddressException|TransportExceptionInterface $exception) {
            $this->loggerService->log(
                logger: "errors",
                level: "ERROR",
                message: "Order {$order->getId()} was marked as shipped but its shipping email could not be sent: " . $exception->getMessage(),
            );
        }
    }
}