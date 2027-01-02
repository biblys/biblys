<?php /** @noinspection PhpMultipleClassDeclarationsInspection */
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


namespace AppBundle\Controller;

use Biblys\Exception\UnreachableExternalServiceException;
use Biblys\Service\Cloud\CloudService;
use Biblys\Service\Config;
use Biblys\Service\CurrentUser;
use Exception;
use Framework\Controller;
use GuzzleHttp\Exception\GuzzleException;
use Propel\Runtime\Exception\PropelException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator;

class CloudController extends Controller
{
    /**
     * @throws PropelException
     * @throws Exception
     * @throws GuzzleException
     */
    public function subscriptionAction(
        Config       $config,
        CloudService $cloud,
        CurrentUser  $currentUser,
    ): Response
    {
        $currentUser->authAdmin();

        $cloudConfig = $config->get("cloud");
        if (!$cloudConfig) {
            throw new ResourceNotFoundException();
        }

        $subscription = null;
        $isUnavailable = false;
        try {
            $subscription = $cloud->refreshSubscription();
        } catch (UnreachableExternalServiceException) {
            $isUnavailable = true;
        }

        return $this->render("AppBundle:Cloud:subscription.html.twig", [
            "subscription" => $subscription,
            "is_unavailable" => $isUnavailable,
        ], isPrivate: true);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function portalAction(
        Request      $request,
        CloudService $cloud,
        CurrentUser  $currentUser,
        UrlGenerator $urlGenerator,
    ): RedirectResponse
    {
        $currentUser->authAdmin();

        $returnUrl = $request->query->get("return_url");
        try {
            $portalUrl = $cloud->getPortalUrl($returnUrl);
        } catch (UnreachableExternalServiceException) {
            $subscriptionUrl = $urlGenerator->generate("main_admin_cloud");
            return new RedirectResponse($subscriptionUrl);
        }

        return new RedirectResponse($portalUrl);
    }
}
