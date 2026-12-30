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


/** @noinspection HttpUrlsUsage */

namespace Biblys\Legacy;

use Biblys\Data\ArticleType;
use Biblys\Exception\InvalidEmailAddressException;
use Biblys\Exception\OrderDetailsValidationException;
use Biblys\Service\CurrentSite;
use Biblys\Service\Mailer;
use Biblys\Test\EntityFactory;
use Biblys\Test\Helpers;
use Biblys\Test\ModelFactory;
use CartManager;
use DateTime;
use Entity\Exception\CartException;
use Exception;
use Mockery;
use Model\Article;
use Model\ArticleQuery;
use Model\Cart;
use Model\OrderQuery;
use OrderManager;
use PHPUnit\Framework\TestCase;
use Propel\Runtime\Exception\PropelException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

require_once(__DIR__."/../../setUp.php");

class OrderDeliveryHelpersTest extends TestCase
{
    /**
     * @throws PropelException
     */
    protected function setUp(): void
    {
        ArticleQuery::create()->deleteAll();
        OrderQuery::create()->deleteAll();
    }

    /**
     * @throws OrderDetailsValidationException
     * @throws Exception
     */
    public function testValidateOrderDetails()
    {
        // given
        $request = new Request();
        $request->request->set("order_firstname", "Victor");
        $request->request->set("order_lastname", "Hugo");
        $request->request->set("order_address1", "Place des Vosges");
        $request->request->set("order_postalcode", "75004");
        $request->request->set("order_city", "Paris");
        $request->request->set("country_id", 1);
        $request->request->set("order_email", "victor.hugo@biblys.fr");
        $request->request->set("cgv_checkbox", 1);
        $request->request->set("order_phone", "");

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")
            ->with("order_phone_required")
            ->andReturn(0);

        $cart = Mockery::mock(Cart::class);
        $cart->shouldReceive("containsDownloadableArticles")->andReturn(false);

        // when
        OrderDeliveryHelpers::validateOrderDetails($request, $currentSite, $cart);

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws OrderDetailsValidationException
     * @throws Exception
     */
    public function testValidateOrderDetailsThrowsWhenPhoneIsRequiredAndMissing()
    {
        // given
        $request = new Request();
        $request->request->set("order_firstname", "Victor");
        $request->request->set("order_lastname", "Hugo");
        $request->request->set("order_address1", "Place des Vosges");
        $request->request->set("order_postalcode", "75004");
        $request->request->set("order_city", "Paris");
        $request->request->set("country_id", 1);
        $request->request->set("order_email", "victor.hugo@biblys.fr");
        $request->request->set("cgv_checkbox", 1);
        $request->request->set("order_phone", "");

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")
            ->with("order_phone_required")
            ->andReturn(1);

        $cart = Mockery::mock(Cart::class);
        $cart->shouldReceive("containsDownloadableArticles")->andReturn(false);

        // then
        $this->expectException(OrderDetailsValidationException::class);
        $this->expectExceptionMessage("Le champ &laquo;&nbsp;Numéro de téléphone&nbsp;&raquo; est obligatoire.");

        // when
        OrderDeliveryHelpers::validateOrderDetails($request, $currentSite, $cart);
    }

    /**
     * @throws OrderDetailsValidationException
     * @throws Exception
     */
    public function testValidateOrderDetailsThrowsWhenPostalCodeIsTooLong()
    {
        // given
        $request = new Request();
        $request->request->set("order_firstname", "Victor");
        $request->request->set("order_lastname", "Hugo");
        $request->request->set("order_address1", "Place des Vosges");
        $request->request->set("order_postalcode", "12345678901234567");
        $request->request->set("order_city", "Paris");
        $request->request->set("country_id", 1);
        $request->request->set("order_email", "victor.hugo@biblys.fr");
        $request->request->set("cgv_checkbox", 1);
        $request->request->set("order_phone", "");

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")
            ->with("order_phone_required")
            ->andReturn(0);

        $cart = Mockery::mock(Cart::class);
        $cart->shouldReceive("containsDownloadableArticles")->andReturn(false);

        // then
        $this->expectException(OrderDetailsValidationException::class);
        $this->expectExceptionMessage(
            "Le champ &laquo;&nbsp;Code Postal&nbsp;&raquo; ne doit pas d&eacute;passer 16 caract&egrave;res."
        );

        // when
        OrderDeliveryHelpers::validateOrderDetails($request, $currentSite, $cart);
    }

    /**
     * @throws OrderDetailsValidationException
     * @throws Exception
     */
    public function testValidateOrderDetailsSucceedsWhenPhoneIsRequiredAndPresent()
    {
        // given
        $request = new Request();
        $request->request->set("order_firstname", "Victor");
        $request->request->set("order_lastname", "Hugo");
        $request->request->set("order_address1", "Place des Vosges");
        $request->request->set("order_postalcode", "75004");
        $request->request->set("order_city", "Paris");
        $request->request->set("country_id", 1);
        $request->request->set("order_email", "victor.hugo@biblys.fr");
        $request->request->set("cgv_checkbox", 1);
        $request->request->set("order_phone", "01234567890");

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")
            ->with("order_phone_required")
            ->andReturn(1);

        $cart = Mockery::mock(Cart::class);
        $cart->shouldReceive("containsDownloadableArticles")->andReturn(false);

        // when
        OrderDeliveryHelpers::validateOrderDetails($request, $currentSite, $cart);

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws OrderDetailsValidationException
     * @throws Exception
     */
    public function testValidateOrderDetailsThrowsWhenCartContainsDownloadableAndCheckboxIsUnchecked()
    {
        // given
        $request = new Request();
        $request->request->set("order_firstname", "Victor");
        $request->request->set("order_lastname", "Hugo");
        $request->request->set("order_address1", "Place des Vosges");
        $request->request->set("order_postalcode", "75004");
        $request->request->set("order_city", "Paris");
        $request->request->set("country_id", 1);
        $request->request->set("order_email", "victor.hugo@biblys.fr");
        $request->request->set("cgv_checkbox", 1);
        $request->request->set("order_phone", "06");

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")
            ->with("order_phone_required")
            ->andReturn(1);

        $cart = Mockery::mock(Cart::class);
        $cart->shouldReceive("containsDownloadableArticles")->andReturn(true);

        // then
        $this->expectException(OrderDetailsValidationException::class);
        $this->expectExceptionMessage(
            "Vous devez accepter les conditions spécifiques au numérique, " .
            "car votre panier contient des articles téléchargeables."
        );

        // when
        OrderDeliveryHelpers::validateOrderDetails($request, $currentSite, $cart);
    }

    /**
     * @throws OrderDetailsValidationException
     * @throws Exception
     */
    public function testValidateOrderDetailsThrowsWhenCartContainsDownloadableAndCheckboxIsChecked()
    {
        // given
        $request = new Request();
        $request->request->set("order_firstname", "Victor");
        $request->request->set("order_lastname", "Hugo");
        $request->request->set("order_address1", "Place des Vosges");
        $request->request->set("order_postalcode", "75004");
        $request->request->set("order_city", "Paris");
        $request->request->set("country_id", 1);
        $request->request->set("order_email", "victor.hugo@biblys.fr");
        $request->request->set("order_phone", "01234567890");
        $request->request->set("cgv_checkbox", 1);
        $request->request->set("downloadable_articles_checkbox", "1");

        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getOption")
            ->with("order_phone_required")
            ->andReturn(1);

        $cart = Mockery::mock(Cart::class);
        $cart->shouldReceive("containsDownloadableArticles")->andReturn(true);

        // when
        OrderDeliveryHelpers::validateOrderDetails($request, $currentSite, $cart);

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws InvalidEmailAddressException
     * @throws PropelException
     * @throws TransportExceptionInterface
     * @throws Exception
     */
    public function testSendOrderConfirmationMail()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $cm = new CartManager();
        $om = new OrderManager();
        $cart = EntityFactory::createCart();
        $article = EntityFactory::createArticle([
            "article_title" => "Le livre dans la commande",
            "article_url" => "le-livre-dans-la-commande",
        ]);
        $copy = EntityFactory::createStock(["article_id" => $article->get("id")]);
        $cm->addStock($cart, $copy);
        $shipping = ModelFactory::createShippingOption(mode: "Colissimo", fee: 560);
        $order = EntityFactory::createOrder(shippingId: $shipping->getId());
        $om->hydrateFromCart($order, $cart);
        $termsPage = ModelFactory::createPage();

        $mailBody = '
            <html lang="fr">
                <head>
                    <meta charset="UTF-8">
                    <title>Commande n° '.$order->get("id").'</title>
                    <style>
                        p {
                            margin-bottom: 5px;
                        }
                    </style>
                </head>
                <body>
                    <p>Bonjour Marie,</p>

                    <p>votre nouvelle commande a bien été enregistrée.</p>

                    <p><strong><a href="http://www.biblys.fr/order/'.$order->get("url").'">Commande n&deg; '.$order->get("id").'</a></strong></p>

                    <p><strong>1 article</strong></p>

                    
                <p>
                    <a href="http://www.biblys.fr/le-livre-dans-la-commande">Le livre dans la commande</a> 
                    (La Blanche n&deg;&nbsp;19)<br>
                    de <br>
                    La Blanche<br>
                    18,99&nbsp;&euro;
                    <br />Emplacement : Paris
                </p>
            

                    <p>
                        ------------------------------<br />
                        Frais de port : 5,60&nbsp;&euro; (Colissimo)<br>
                        Total : 24,59&nbsp;&euro;
                    </p>

                    

                    <p><strong>Adresse d’expédition :</strong></p>

                    <p>
                         Marie Golade<br />
                        <br />
                        
                         <br />
                        France
                    </p>

                    

                    <p>
                        Si ce n’est pas déjà fait, vous pouvez payer votre commande à l’adresse ci-dessous :<br />
                        https://www.biblys.fr/order/'.$order->get("url").'
                    </p>
                    
                    
                    <p>
                        Consultez nos conditions générales de vente :<br />
                        http://www.biblys.fr/page/'.$termsPage->getUrl().'
                    </p>
                

                    <p>Merci pour votre commande !</p>
                </body>
            </html>
        ';
        
        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")
            ->with(
                "customer@paronymie.fr",
                "Commande n° {$order->get("id")}",
                $mailBody
            )
            ->andReturn(true);
        $mailer->shouldReceive("send")
            ->with(
                "contact@paronymie.fr",
                "Commande n° {$order->get("id")}",
                $mailBody,
                ['contact@paronymie.fr' => 'Marie Golade'],
                ['reply-to' => 'customer@paronymie.fr'],
            )
            ->andReturn(true);

        // when
        OrderDeliveryHelpers::sendOrderConfirmationMail(
            OrderQuery::create()->findPk($order->get("id")),
            $shipping,
            $mailer,
            $currentSite,
            false,
            $termsPage,
        );

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws Exception
     */
    public function testSendOrderConfirmationMailExcludesDownloadMessageForServiceType()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $cm = new CartManager();
        $om = new OrderManager();
        $cart = EntityFactory::createCart();
        $article = EntityFactory::createArticle([
            "type_id" => ArticleType::SUBSCRIPTION_CPPAP,
            "article_title" => "Abonnement CPPAP dans la commande",
            "article_url" => "abonnement-cppap-dans-la-commande",
        ]);
        $copy = EntityFactory::createStock(["article_id" => $article->get("id")]);
        $cm->addStock($cart, $copy);
        $shipping = ModelFactory::createShippingOption(mode: "Colissimo", fee: 560);
        $order = EntityFactory::createOrder(shippingId: $shipping->getId());
        $om->hydrateFromCart($order, $cart);
        $termsPage = ModelFactory::createPage();

        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")
            ->withArgs(fn ($to, $subject, $body) => !str_contains(
                $body,
                "vous pourrez télécharger les articles numériques de votre commande"
            ))
            ->twice()
            ->andReturn(true);

        // when
        OrderDeliveryHelpers::sendOrderConfirmationMail(
            OrderQuery::create()->findPk($order->get("id")),
            $shipping,
            $mailer,
            $currentSite,
            false,
            $termsPage,
        );

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws Exception
     */
    public function testSendOrderConfirmationMailIncludesDownloadMessageForDownloadableType()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $cm = new CartManager();
        $om = new OrderManager();
        $cart = EntityFactory::createCart();
        $article = EntityFactory::createArticle([
            "type_id" => ArticleType::EBOOK,
            "article_title" => "Ebook dans la commande",
            "article_url" => "ebook-dans-la-commande",
        ]);
        $copy = EntityFactory::createStock(["article_id" => $article->get("id")]);
        $cm->addStock($cart, $copy);
        $shipping = ModelFactory::createShippingOption(mode: "Colissimo", fee: 560);
        $order = EntityFactory::createOrder(shippingId: $shipping->getId());
        $om->hydrateFromCart($order, $cart);
        $termsPage = ModelFactory::createPage();

        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")
            ->withArgs(fn ($to, $subject, $body) => str_contains(
                $body,
                "vous pourrez télécharger les articles numériques de votre commande"
            ))
            ->twice()
            ->andReturn(true);

        // when
        OrderDeliveryHelpers::sendOrderConfirmationMail(
            OrderQuery::create()->findPk($order->get("id")),
            $shipping,
            $mailer,
            $currentSite,
            false,
            $termsPage,
        );

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws InvalidEmailAddressException
     * @throws PropelException
     * @throws TransportExceptionInterface
     * @throws Exception
     */
    public function testSendOrderConfirmationMailWithMondialRelayShipping()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $cm = new CartManager();
        $om = new OrderManager();
        $cart = EntityFactory::createCart();
        $article = EntityFactory::createArticle([
            "article_title" => "Le livre au point retrait",
            "article_url" => "le-livre-au-point-retrait",
        ]);
        $copy = EntityFactory::createStock(["article_id" => $article->get("id")]);
        $cm->addStock($cart, $copy);
        $shipping = ModelFactory::createShippingOption(type: "mondial-relay", mode: "Mondial Relay", fee: 999);
        $order = EntityFactory::createOrder(firstName: "Rondial", lastName: "Melay", shippingId: $shipping->getId(), mondialRelayPickupPointCode: "001234");
        $om->hydrateFromCart($order, $cart);
        $termsPage = ModelFactory::createPage();

        $mailBody = '
            <html lang="fr">
                <head>
                    <meta charset="UTF-8">
                    <title>Commande n° '.$order->get("id").'</title>
                    <style>
                        p {
                            margin-bottom: 5px;
                        }
                    </style>
                </head>
                <body>
                    <p>Bonjour Rondial,</p>

                    <p>votre nouvelle commande a bien été enregistrée.</p>

                    <p><strong><a href="http://www.biblys.fr/order/'.$order->get("url").'">Commande n&deg; '.$order->get("id").'</a></strong></p>

                    <p><strong>1 article</strong></p>

                    
                <p>
                    <a href="http://www.biblys.fr/le-livre-au-point-retrait">Le livre au point retrait</a> 
                    (La Blanche n&deg;&nbsp;19)<br>
                    de <br>
                    La Blanche<br>
                    18,99&nbsp;&euro;
                    <br />Emplacement : Paris
                </p>
            

                    <p>
                        ------------------------------<br />
                        Frais de port : 9,99&nbsp;&euro; (Mondial Relay)<br>
                        Total : 28,98&nbsp;&euro;
                    </p>

                    

                    <p><strong>Adresse d’expédition :</strong></p>

                    <p>
                        Rondial Melay<br />
                        Point Mondial Relay n° 001234
                        <a href="https://www.biblys.fr/order/'.$order->get("url").'">Plus d’infos</a>
                    </p>

                    

                    <p>
                        Si ce n’est pas déjà fait, vous pouvez payer votre commande à l’adresse ci-dessous :<br />
                        https://www.biblys.fr/order/'.$order->get("url").'
                    </p>
                    
                    
                    <p>
                        Consultez nos conditions générales de vente :<br />
                        http://www.biblys.fr/page/'.$termsPage->getUrl().'
                    </p>
                

                    <p>Merci pour votre commande !</p>
                </body>
            </html>
        ';

        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")
            ->with(
                "customer@paronymie.fr",
                "Commande n° {$order->get("id")}",
                $mailBody
            )
            ->andReturn(true);
        $mailer->shouldReceive("send")
            ->with(
                "contact@paronymie.fr",
                "Commande n° {$order->get("id")}",
                $mailBody,
                ['contact@paronymie.fr' => 'Rondial Melay'],
                ['reply-to' => 'customer@paronymie.fr'],
            )
            ->andReturn(true);

        // when
        OrderDeliveryHelpers::sendOrderConfirmationMail(
            OrderQuery::create()->findPk($order->get("id")),
            $shipping,
            $mailer,
            $currentSite,
            false,
            $termsPage,
        );

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws InvalidEmailAddressException
     * @throws PropelException
     * @throws TransportExceptionInterface
     * @throws Exception
     */
    public function testSendOrderConfirmationMailWithSubjectPrefix()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("getOption")
            ->with("order_mail_subject_prefix")
            ->andReturn("PARONYMIE ·");
        $cm = new CartManager();
        $om = new OrderManager();
        $cart = EntityFactory::createCart();
        $article = EntityFactory::createArticle();
        $copy = EntityFactory::createStock(["article_id" => $article->get("id")]);
        $cm->addStock($cart, $copy);
        $order = EntityFactory::createOrder();
        $om->hydrateFromCart($order, $cart);
        $shipping = ModelFactory::createShippingOption();
        $termsPage = ModelFactory::createPage();

        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")
            ->with(
                "customer@paronymie.fr",
                "Commande n° {$order->get("id")}",
                Mockery::any()
            )
            ->andReturn(true);
        $mailer->shouldReceive("send")
            ->with(
                "contact@paronymie.fr",
                "PARONYMIE · Commande n° {$order->get("id")}",
                Mockery::any(),
                ['contact@paronymie.fr' => 'Marie Golade'],
                ['reply-to' => 'customer@paronymie.fr'],
            )
            ->andReturn(true);

        // when
        OrderDeliveryHelpers::sendOrderConfirmationMail(
            OrderQuery::create()->findPk($order->get("id")),
            $shipping,
            $mailer,
            $currentSite,
            false,
            $termsPage,
        );

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws InvalidEmailAddressException
     * @throws PropelException
     * @throws TransportExceptionInterface
     * @throws Exception
     */
    public function testSendConfirmationMailOnOrderUpdate()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $cm = new CartManager();
        $om = new OrderManager();
        $cart = EntityFactory::createCart();
        $article = EntityFactory::createArticle([
            "article_title" => "Le livre dans la commande mise à jour",
            "article_url" => "le-livre-dans-la-commande-mise-a-jour",
        ]);
        $copy = EntityFactory::createStock(["article_id" => $article->get("id")]);
        $cm->addStock($cart, $copy);
        $shipping = ModelFactory::createShippingOption(mode: "Colissimo", fee: 560);
        $order = EntityFactory::createOrder(shippingId: $shipping->getId());
        $om->hydrateFromCart($order, $cart);
        $termsPage = ModelFactory::createPage();

        $mailBody = '
            <html lang="fr">
                <head>
                    <meta charset="UTF-8">
                    <title>Commande n° '.$order->get("id").' (mise à jour)</title>
                    <style>
                        p {
                            margin-bottom: 5px;
                        }
                    </style>
                </head>
                <body>
                    <p>Bonjour Marie,</p>

                    <p>votre commande a été mise à jour.</p>

                    <p><strong><a href="http://www.biblys.fr/order/'.$order->get("url").'">Commande n&deg; '.$order->get("id").'</a></strong></p>

                    <p><strong>1 article</strong></p>

                    
                <p>
                    <a href="http://www.biblys.fr/le-livre-dans-la-commande-mise-a-jour">Le livre dans la commande mise à jour</a> 
                    (La Blanche n&deg;&nbsp;19)<br>
                    de <br>
                    La Blanche<br>
                    18,99&nbsp;&euro;
                    <br />Emplacement : Paris
                </p>
            

                    <p>
                        ------------------------------<br />
                        Frais de port : 5,60&nbsp;&euro; (Colissimo)<br>
                        Total : 24,59&nbsp;&euro;
                    </p>

                    

                    <p><strong>Adresse d’expédition :</strong></p>

                    <p>
                         Marie Golade<br />
                        <br />
                        
                         <br />
                        France
                    </p>

                    

                    <p>
                        Si ce n’est pas déjà fait, vous pouvez payer votre commande à l’adresse ci-dessous :<br />
                        https://www.biblys.fr/order/'.$order->get("url").'
                    </p>
                    
                    
                    <p>
                        Consultez nos conditions générales de vente :<br />
                        http://www.biblys.fr/page/'.$termsPage->getUrl().'
                    </p>
                

                    <p>Merci pour votre commande !</p>
                </body>
            </html>
        ';

        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")
            ->with(
                "customer@paronymie.fr",
                "Commande n° {$order->get("id")} (mise à jour)",
                $mailBody,
            )
            ->andReturn(true);
        $mailer->shouldReceive("send")
            ->with(
                "contact@paronymie.fr",
                "Commande n° {$order->get("id")} (mise à jour)",
                $mailBody,
                ['contact@paronymie.fr' => 'Marie Golade'],
                ['reply-to' => 'customer@paronymie.fr'],
            )
            ->andReturn(true);


        // when
        OrderDeliveryHelpers::sendOrderConfirmationMail(
            OrderQuery::create()->findPk($order->get("id")),
            $shipping,
            $mailer,
            $currentSite,
            true,
            $termsPage,
        );

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws InvalidEmailAddressException
     * @throws PropelException
     * @throws TransportExceptionInterface
     * @throws Exception
     */
    public function testSendOrderConfirmationMailEscapesCustomerInput()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $order = ModelFactory::createOrder(
            firstName: "<b>Silas</b>",
            lastName: "<i>Coade</i>",
            address1: "<u>1 rue de la Fissure</u>",
            address2: "<s>Bâtiment A</s><br />Appartement 2",
            postalCode: "<p>33",
            city: "<em>Bordeaux</em>",
        );
        $order->setTitle("<q>Mx</q>");
        $order->setComment("<script>alert(1)</script>\nMerci");
        $order->save();

        $sentBodies = [];
        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")->andReturnUsing(
            function (string $to, string $subject, string $body) use (&$sentBodies) {
                $sentBodies[] = $body;
                return true;
            }
        );

        // when
        OrderDeliveryHelpers::sendOrderConfirmationMail($order, null, $mailer, $currentSite, false, null);

        // then
        $body = $sentBodies[0];
        $this->assertStringContainsString("<p>Bonjour &lt;b&gt;Silas&lt;/b&gt;,</p>", $body);
        $this->assertStringContainsString("&lt;q&gt;Mx&lt;/q&gt; &lt;b&gt;Silas&lt;/b&gt; &lt;i&gt;Coade&lt;/i&gt;<br />", $body);
        $this->assertStringContainsString("&lt;u&gt;1 rue de la Fissure&lt;/u&gt;<br />", $body);
        $this->assertStringContainsString("&lt;s&gt;Bâtiment A&lt;/s&gt; Appartement 2<br>", $body);
        $this->assertStringContainsString("&lt;p&gt;33 &lt;em&gt;Bordeaux&lt;/em&gt;<br />", $body);
        $this->assertStringContainsString("&lt;script&gt;alert(1)&lt;/script&gt;<br />\nMerci", $body);
    }

    /**
     * @throws InvalidEmailAddressException
     * @throws PropelException
     * @throws TransportExceptionInterface
     * @throws Exception
     */
    public function testSendOrderConfirmationMailEscapesPickupPointCode()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = Mockery::mock(CurrentSite::class);
        $currentSite->shouldReceive("getSite")->andReturn($site);
        $currentSite->shouldReceive("getOption")->andReturn(null);
        $shipping = ModelFactory::createShippingOption(type: "mondial-relay", mode: "Mondial Relay", fee: 999);
        $order = ModelFactory::createOrder(
            firstName: "<b>Silas</b>",
            mondialRelayPickupPointCode: "<b>1</b>",
        );

        $sentBodies = [];
        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive("send")->andReturnUsing(
            function (string $to, string $subject, string $body) use (&$sentBodies) {
                $sentBodies[] = $body;
                return true;
            }
        );

        // when
        OrderDeliveryHelpers::sendOrderConfirmationMail($order, $shipping, $mailer, $currentSite, false, null);

        // then
        $body = $sentBodies[0];
        $this->assertStringContainsString("&lt;b&gt;Silas&lt;/b&gt; Coade<br />", $body);
        $this->assertStringContainsString("Point Mondial Relay n° &lt;b&gt;1&lt;/b&gt;", $body);
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidateCartContentWhenCartIsEmpty()
    {
        // given
        $site = ModelFactory::createSite();
        $cart = ModelFactory::createCart();
        $currentSite = new CurrentSite($site);

        // when
        $exception = Helpers::runAndCatchException(function() use($currentSite, $cart) {
            OrderDeliveryHelpers::validateCartContent($currentSite, $cart);
        });

        // then
        $this->assertInstanceOf(CartException::class, $exception);
        $this->assertEquals("Le panier est vide.", $exception->getMessage());
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidateCartContentWhenCartContainsPrivatelyPrintedArticle()
    {
        // given
        $site = ModelFactory::createSite();
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle(
            title: "HorsCo", availabilityDilicom: Article::AVAILABILITY_PRIVATELY_PRINTED
        );
        ModelFactory::createStockItem(article: $article, cart: $cart);
        $currentSite = new CurrentSite($site);

        // when
        $exception = Helpers::runAndCatchException(function() use($currentSite, $cart) {
            OrderDeliveryHelpers::validateCartContent($currentSite, $cart);
        });

        // then
        $this->assertInstanceOf(CartException::class, $exception);
        $this->assertEquals(
            "Le panier contient un article hors-commerce : HorsCo.",
            $exception->getMessage()
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidateCartContentWhenSpecialOfferIsNotActive()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = new CurrentSite($site);
        $cart = ModelFactory::createCart();

        $targetCollection = ModelFactory::createCollection(name: "Collection cible");
        $freeArticle = ModelFactory::createArticle(
            title: "Trotar",
            collection: $targetCollection,
            availabilityDilicom: Article::AVAILABILITY_PRIVATELY_PRINTED,
        );
        ModelFactory::createStockItem(article: $freeArticle, cart: $cart);

        $article1 = ModelFactory::createArticle(collection: $targetCollection);
        ModelFactory::createStockItem(article: $article1, cart: $cart);
        $article2 = ModelFactory::createArticle(collection: $targetCollection);
        ModelFactory::createStockItem(article: $article2, cart: $cart);

        ModelFactory::createSpecialOffer(
            name: "Cado",
            targetCollection: $targetCollection,
            freeArticle: $freeArticle,
            targetQuantity: 1,
            startDate: new DateTime("- 1 day"),
            endDate: new DateTime("yesterday"),
        );

        // when
        $exception = Helpers::runAndCatchException(function() use($currentSite, $cart) {
            OrderDeliveryHelpers::validateCartContent($currentSite, $cart);
        });

        // then
        $this->assertInstanceOf(CartException::class, $exception);
        $this->assertEquals(
            "Le panier contient un article hors-commerce : Trotar.",
            $exception->getMessage()
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidateCartContentWhenSpecialOfferConditionsAreNotMet()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = new CurrentSite($site);
        $cart = ModelFactory::createCart();

        $targetCollection = ModelFactory::createCollection(name: "Collection cible");
        $freeArticle = ModelFactory::createArticle(
            title: "Cékado",
            collection: $targetCollection,
            availabilityDilicom: Article::AVAILABILITY_PRIVATELY_PRINTED,
        );
        ModelFactory::createStockItem(article: $freeArticle, cart: $cart);

        ModelFactory::createSpecialOffer(
            name: "Cado",
            targetCollection: $targetCollection,
            freeArticle: $freeArticle,
        );

        $article1 = ModelFactory::createArticle(collection: $targetCollection);
        ModelFactory::createStockItem(article: $article1, cart: $cart);

        // when
        $exception = Helpers::runAndCatchException(function() use($currentSite, $cart) {
            OrderDeliveryHelpers::validateCartContent($currentSite, $cart);
        });

        // then
        $this->assertInstanceOf(CartException::class, $exception);
        $this->assertEquals(
            "Votre panier ne remplit pas les conditions pour bénéficier de l'offre spéciale Cado.",
            $exception->getMessage()
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidateCartContentWhenSpecialOfferFreeArticleIsMoreThanOnceInCart()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = new CurrentSite($site);
        $cart = ModelFactory::createCart();

        $targetCollection = ModelFactory::createCollection(name: "Collection cible");
        $freeArticle = ModelFactory::createArticle(
            title: "Cékado",
            collection: $targetCollection,
            availabilityDilicom: Article::AVAILABILITY_PRIVATELY_PRINTED,
        );
        ModelFactory::createStockItem(article: $freeArticle, cart: $cart);
        ModelFactory::createStockItem(article: $freeArticle, cart: $cart);

        ModelFactory::createSpecialOffer(
            name: "Cado",
            targetCollection: $targetCollection,
            freeArticle: $freeArticle,
        );

        $article1 = ModelFactory::createArticle(collection: $targetCollection);
        ModelFactory::createStockItem(article: $article1, cart: $cart);
        $article2 = ModelFactory::createArticle(collection: $targetCollection);
        ModelFactory::createStockItem(article: $article2, cart: $cart);

        // when
        $exception = Helpers::runAndCatchException(function() use($currentSite, $cart) {
            OrderDeliveryHelpers::validateCartContent($currentSite, $cart);
        });

        // then
        $this->assertInstanceOf(CartException::class, $exception);
        $this->assertEquals(
            "Un panier ne peut pas contenir plusieurs articles offerts",
            $exception->getMessage()
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidateCartContentWhenCartMeetsConditionsForSpecialOffer()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = new CurrentSite($site);
        $cart = ModelFactory::createCart();

        $targetCollection = ModelFactory::createCollection(name: "Collection cible");
        $freeArticle = ModelFactory::createArticle(
            title: "Cékado",
            collection: $targetCollection,
            availabilityDilicom: Article::AVAILABILITY_PRIVATELY_PRINTED,
        );
        ModelFactory::createStockItem(article: $freeArticle, cart: $cart);

        ModelFactory::createSpecialOffer(
            targetCollection: $targetCollection, freeArticle: $freeArticle,
        );

        $article1 = ModelFactory::createArticle(collection: $targetCollection);
        ModelFactory::createStockItem(article: $article1, cart: $cart);
        $article2 = ModelFactory::createArticle(collection: $targetCollection);
        ModelFactory::createStockItem(article: $article2, cart: $cart);

        // when
        OrderDeliveryHelpers::validateCartContent($currentSite, $cart);

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidateCartContentWhenSpecialOfferAmountConditionIsNotMet()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = new CurrentSite($site);
        $cart = ModelFactory::createCart();

        $freeArticle = ModelFactory::createArticle(
            title: "Cékado",
            availabilityDilicom: Article::AVAILABILITY_PRIVATELY_PRINTED,
        );
        ModelFactory::createStockItem(article: $freeArticle, cart: $cart);

        ModelFactory::createSpecialOffer(
            name: "Cado",
            targetCollection: null,
            targetQuantity: null,
            targetAmount: 3000,
            freeArticle: $freeArticle,
        );

        $article1 = ModelFactory::createArticle();
        ModelFactory::createStockItem(article: $article1, cart: $cart, sellingPrice: 1000);

        // when
        $exception = Helpers::runAndCatchException(function() use($currentSite, $cart) {
            OrderDeliveryHelpers::validateCartContent($currentSite, $cart);
        });

        // then
        $this->assertInstanceOf(CartException::class, $exception);
        $this->assertEquals(
            "Votre panier ne remplit pas les conditions pour bénéficier de l'offre spéciale Cado.",
            $exception->getMessage()
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidateCartContentWhenSpecialOfferAmountConditionIsMet()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = new CurrentSite($site);
        $cart = ModelFactory::createCart();

        $freeArticle = ModelFactory::createArticle(
            title: "Cékado",
            availabilityDilicom: Article::AVAILABILITY_PRIVATELY_PRINTED,
        );
        ModelFactory::createStockItem(article: $freeArticle, cart: $cart);

        ModelFactory::createSpecialOffer(
            name: "Cado",
            targetCollection: null,
            targetQuantity: null,
            targetAmount: 3000,
            freeArticle: $freeArticle,
        );

        $article1 = ModelFactory::createArticle();
        ModelFactory::createStockItem(article: $article1, cart: $cart, sellingPrice: 3000);

        // when
        OrderDeliveryHelpers::validateCartContent($currentSite, $cart);

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidateCartContentWhenSpecialOfferHasBothConditionsAndOnlyAmountIsMet()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = new CurrentSite($site);
        $cart = ModelFactory::createCart();

        $targetCollection = ModelFactory::createCollection(name: "Collection cible");
        $freeArticle = ModelFactory::createArticle(
            title: "Cékado",
            collection: $targetCollection,
            availabilityDilicom: Article::AVAILABILITY_PRIVATELY_PRINTED,
        );
        ModelFactory::createStockItem(article: $freeArticle, cart: $cart);

        ModelFactory::createSpecialOffer(
            name: "Cado",
            targetCollection: $targetCollection,
            targetQuantity: 2,
            targetAmount: 1000,
            freeArticle: $freeArticle,
        );

        $article1 = ModelFactory::createArticle(collection: $targetCollection);
        ModelFactory::createStockItem(article: $article1, cart: $cart, sellingPrice: 1000);

        // when
        $exception = Helpers::runAndCatchException(function() use($currentSite, $cart) {
            OrderDeliveryHelpers::validateCartContent($currentSite, $cart);
        });

        // then
        $this->assertInstanceOf(CartException::class, $exception);
        $this->assertEquals(
            "Votre panier ne remplit pas les conditions pour bénéficier de l'offre spéciale Cado.",
            $exception->getMessage()
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidateCartContentWhenSpecialOfferHasBothConditionsAndBothAreMet()
    {
        // given
        $site = ModelFactory::createSite();
        $currentSite = new CurrentSite($site);
        $cart = ModelFactory::createCart();

        $targetCollection = ModelFactory::createCollection(name: "Collection cible");
        $freeArticle = ModelFactory::createArticle(
            title: "Cékado",
            collection: $targetCollection,
            availabilityDilicom: Article::AVAILABILITY_PRIVATELY_PRINTED,
        );
        ModelFactory::createStockItem(article: $freeArticle, cart: $cart);

        ModelFactory::createSpecialOffer(
            name: "Cado",
            targetCollection: $targetCollection,
            targetQuantity: 1,
            targetAmount: 1000,
            freeArticle: $freeArticle,
        );

        $article1 = ModelFactory::createArticle(collection: $targetCollection);
        ModelFactory::createStockItem(article: $article1, cart: $cart, sellingPrice: 1000);

        // when
        OrderDeliveryHelpers::validateCartContent($currentSite, $cart);

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testValidateCartContentWhenCartIsOk()
    {
        // given
        $site = ModelFactory::createSite();
        $cart = ModelFactory::createCart();
        ModelFactory::createStockItem(cart: $cart);
        $currentSite = new CurrentSite($site);

        // when
        OrderDeliveryHelpers::validateCartContent($currentSite, $cart);

        // then
        $this->expectNotToPerformAssertions();
    }

    /**
     * #getCountryInput
     */

    /**
     * @throws PropelException
     */
    public function testGetCountryInput()
    {
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle();
        ModelFactory::createStockItem(article: $article, cart: $cart);
        $country = ModelFactory::createCountry(name: "Le Pays du jamais");

        // when
        $countryInput = OrderDeliveryHelpers::getCountryInput($cart, $country->getId());

        // then
        $this->assertEquals(
            '
            <input type="text" class="order-delivery-form__input" value="Le Pays du jamais" readonly>
            <input type="hidden" name="country_id" value="'.$country->getId().'">
            <a class="btn btn-light" href="/pages/cart">modifier</a>
        ',
            $countryInput
        );
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testGetCountryInputWith0AsCountryId()
    {
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle();
        ModelFactory::createStockItem(article: $article, cart: $cart);

        // when
        $error = Helpers::runAndCatchException(fn() =>
        OrderDeliveryHelpers::getCountryInput($cart, countryId: 0)
        );

        // then
        $this->assertInstanceOf(BadRequestHttpException::class, $error);
        $this->assertEquals("The country_id parameter is required when cart needs shipping.", $error->getMessage());
    }

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testGetCountryInputWithUnknownCountry()
    {
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle();
        ModelFactory::createStockItem(article: $article, cart: $cart);

        // when
        $error = Helpers::runAndCatchException(fn() =>
            OrderDeliveryHelpers::getCountryInput($cart, countryId: 999)
        );

        // then
        $this->assertInstanceOf(BadRequestHttpException::class, $error);
        $this->assertEquals("The country_id parameter must match an existing country.", $error->getMessage());
    }

    /** calculateShippingFees */

    /**
     * @throws PropelException
     * @throws Exception
     */
    public function testCalculateShippingFeesRefusesArchivedOption(): void
    {
        // given
        $cart = ModelFactory::createCart();
        $article = ModelFactory::createArticle();
        ModelFactory::createStockItem(article: $article, cart: $cart);
        $shippingOption = ModelFactory::createShippingOption(isArchived: true);

        // when
        $error = Helpers::runAndCatchException(fn() =>
            OrderDeliveryHelpers::calculateShippingFees($cart, $shippingOption->getId())
        );

        // then
        $this->assertInstanceOf(BadRequestHttpException::class, $error);
        $this->assertEquals("Frais de port incorrect.", $error->getMessage());
    }
}
