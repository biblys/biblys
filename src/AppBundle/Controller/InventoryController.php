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


namespace AppBundle\Controller;

use Biblys\Service\BodyParamsService;
use Biblys\Service\CurrentSite;
use Biblys\Service\CurrentUser;
use Biblys\Service\QueryParamsService;
use Biblys\Service\TemplateService;
use Framework\Controller;
use Model\Inventory;
use Model\InventoryItem;
use Propel\Runtime\Exception\PropelException;
use Repository\InventoryItemRepository;
use Repository\InventoryRepository;
use Repository\StockRepository;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator;

class InventoryController extends Controller
{
    private const IMPORT_BATCH_SIZE = 100;

    public function __construct(
        private readonly InventoryRepository $inventoryRepository = new InventoryRepository(),
        private readonly InventoryItemRepository $itemRepository = new InventoryItemRepository(),
        private readonly StockRepository $stockRepository = new StockRepository(),
    )
    {
    }

    /**
     * @route GET /admin/inventories/
     */
    public function indexAction(CurrentUser $currentUser, TemplateService $templateService): Response
    {
        $currentUser->authAdmin();

        $inventories = $this->inventoryRepository->findAll();

        return $templateService->renderResponse("AppBundle:Inventory:index.html.twig", [
            "inventories" => $inventories,
        ], isPrivate: true);
    }

    /**
     * @route POST /admin/inventories/
     * @throws PropelException
     */
    public function createAction(
        BodyParamsService $bodyParams,
        CurrentUser $currentUser,
        UrlGenerator $urlGenerator,
    ): RedirectResponse
    {
        $currentUser->authAdmin();

        $bodyParams->parse(["title" => ["type" => "string", "mb_max_length" => 32]]);
        $title = trim($bodyParams->get("title"));
        if ($title === "") {
            throw new BadRequestHttpException("Parameter 'title' is required");
        }

        $inventory = new Inventory();
        $inventory->setTitle($title);
        $this->inventoryRepository->save($inventory);

        $inventoryUrl = $urlGenerator->generate("inventory_show", ["id" => $inventory->getId()]);
        return new RedirectResponse($inventoryUrl);
    }

    /**
     * @route GET /admin/inventories/{id}/{mode}
     * @throws PropelException
     */
    public function showAction(
        CurrentUser $currentUser,
        TemplateService $templateService,
        $id,
        $mode = null,
    ): Response
    {
        $currentUser->authAdmin();

        $inventory = $this->_getInventory($id);

        if ($mode === "discrepancies") {
            $items = $this->itemRepository->findDiscrepanciesByInventory($inventory);
        } else {
            $limit = $mode === "all" ? null : 10;
            $items = $this->itemRepository->findByInventory($inventory, $limit);
        }

        return $templateService->renderResponse("AppBundle:Inventory:show.html.twig", [
            "inventory" => $inventory,
            "items" => $items,
        ], isPrivate: true);
    }

    /**
     * Adds one copy of the scanned EAN to the inventory.
     *
     * @route POST /admin/inventories/{id}
     * @throws PropelException
     */
    public function itemAddAction(
        BodyParamsService $bodyParams,
        CurrentUser $currentUser,
        UrlGenerator $urlGenerator,
        CurrentSite $currentSite,
        $id,
    ): RedirectResponse
    {
        $currentUser->authAdmin();

        $inventory = $this->_getInventory($id);
        $bodyParams->parse(["ean" => ["type" => "string"]]);
        $ean = $bodyParams->get("ean");
        $this->_addCopy($inventory, $ean, $currentSite);

        $inventoryUrl = $urlGenerator->generate("inventory_show", ["id" => $inventory->getId()]);
        return new RedirectResponse($inventoryUrl);
    }

    /**
     * @route GET /admin/inventories/{id}/import
     */
    public function importFormAction(CurrentUser $currentUser, TemplateService $templateService, $id): Response
    {
        $currentUser->authAdmin();

        $inventory = $this->_getInventory($id);

        return $templateService->renderResponse("AppBundle:Inventory:import.html.twig", [
            "inventory" => $inventory,
        ], isPrivate: true);
    }

    /**
     * Imports the stock at a given date into the inventory, one batch per request.
     *
     * @route GET /admin/inventories/{id}/import/stock
     * @throws PropelException
     */
    public function importBatchAction(
        QueryParamsService $queryParams,
        CurrentUser $currentUser,
        UrlGenerator $urlGenerator,
        TemplateService $templateService,
        $id,
    ): Response
    {
        $currentUser->authAdmin();

        $inventory = $this->_getInventory($id);
        $queryParams->parse([
            "date" => ["type" => "date"],
            "offset" => ["type" => "numeric", "min" => 0, "default" => 0],
        ]);
        $date = $queryParams->get("date");
        $offset = $queryParams->getInteger("offset");

        $isFirstBatch = $offset === 0;
        if ($isFirstBatch) {
            $this->itemRepository->resetStocks($inventory);
        }

        $stockDate = "$date 23:59:59";
        $total = $this->stockRepository->countEansWithNewItemsInStockAt($stockDate);
        $this->_importStockBatch($inventory, $stockDate, $offset);

        $nextStepUrl = $urlGenerator->generate("inventory_import_batch", [
            "id" => $inventory->getId(),
            "offset" => $offset + self::IMPORT_BATCH_SIZE,
            "date" => $date,
        ]);
        $progress = $total > 0 ? round($offset / $total * 100) : 0;

        return $templateService->renderResponse("AppBundle:Inventory:import_batch.html.twig", [
            "inventory" => $inventory,
            "importInProgress" => $offset < $total,
            "total" => $total,
            "progress" => $progress,
            "nextStepUrl" => $nextStepUrl,
        ], isPrivate: true);
    }

    /**
     * Deletes the whole inventory line.
     *
     * @route GET /admin/inventories/{inventory_id}/item/{id}/delete
     * @throws PropelException
     */
    public function itemDeleteAction(
        CurrentUser $currentUser,
        UrlGenerator $urlGenerator,
        $inventory_id,
        $id,
    ): RedirectResponse
    {
        $currentUser->authAdmin();

        $inventory = $this->_getInventory($inventory_id);
        $item = $this->_getItem($inventory, $id);
        $this->itemRepository->delete($item);

        $inventoryUrl = $urlGenerator->generate("inventory_show", ["id" => $inventory->getId()]);
        return new RedirectResponse($inventoryUrl);
    }

    /**
     * Removes one copy from the inventory line.
     *
     * @route GET /admin/inventories/{inventory_id}/item/{id}/remove
     * @throws PropelException
     */
    public function itemRemoveAction(
        CurrentUser $currentUser,
        UrlGenerator $urlGenerator,
        $inventory_id,
        $id,
    ): RedirectResponse
    {
        $currentUser->authAdmin();

        $inventory = $this->_getInventory($inventory_id);
        $item = $this->_getItem($inventory, $id);

        if ($item->getQuantity() > 0) {
            $item->setQuantity($item->getQuantity() - 1);
            $this->itemRepository->save($item);
        }

        $inventoryUrl = $urlGenerator->generate("inventory_show", ["id" => $inventory->getId()]);
        return new RedirectResponse($inventoryUrl);
    }

    private function _getInventory($id): Inventory
    {
        $inventory = $this->inventoryRepository->findById((int) $id);
        if (!$inventory) {
            throw new ResourceNotFoundException("Inventory $id not found.");
        }

        return $inventory;
    }

    /**
     * @throws PropelException
     */
    private function _getItem(Inventory $inventory, $id): InventoryItem
    {
        $item = $this->itemRepository->findByInventoryAndId($inventory, (int) $id);
        if (!$item) {
            throw new ResourceNotFoundException("Item $id not found.");
        }

        return $item;
    }

    /**
     * @throws PropelException
     */
    private function _addCopy(Inventory $inventory, string $ean, CurrentSite $currentSite): void
    {
        $item = $this->itemRepository->findByEanOrInstantiate($inventory, $ean);
        $availableCopies = $this->stockRepository->countAvailableNewItemsByEan($ean, $currentSite);

        $item->setQuantity($item->getQuantity() + 1);
        $item->setStock($availableCopies);
        $this->itemRepository->save($item);
    }

    /**
     * @throws PropelException
     */
    private function _importStockBatch(Inventory $inventory, string $date, int $offset): void
    {
        $counts = $this->stockRepository->countNewItemsByEanInStockAt($date, $offset, self::IMPORT_BATCH_SIZE);

        foreach ($counts as $ean => $count) {
            $item = $this->itemRepository->findByEanOrInstantiate($inventory, (string) $ean);
            $item->setStock($count);
            $this->itemRepository->save($item);
        }
    }
}
