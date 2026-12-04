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


namespace Command;

use Biblys\Service\Config;
use Biblys\Service\CurrentSite;
use Biblys\Service\Images\ImagesService;
use Biblys\Test\ModelFactory;
use Exception;
use Model\Image;
use Model\ImageQuery;
use PHPUnit\Framework\TestCase;
use Propel\Runtime\Exception\PropelException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;

class CleanImagesCommandTest extends TestCase
{
    /**
     * @throws PropelException
     */
    public function setUp(): void
    {
        ImageQuery::create()->deleteAll();
    }

    /**
     * @throws Exception
     */
    public function testCommandKeepsImagesWhoseModelExists(): void
    {
        // given
        $images = [
            $this->_createImage(type: "cover", article: ModelFactory::createArticle()),
            $this->_createImage(type: "logo", publisher: ModelFactory::createPublisher()),
            $this->_createImage(type: "portrait", contributor: ModelFactory::createContributor()),
            $this->_createImage(type: "photo", stockItem: ModelFactory::createStockItem()),
            $this->_createImage(type: "illustration", post: ModelFactory::createPost()),
            $this->_createImage(type: "illustration", event: ModelFactory::createEvent()),
        ];

        // when
        $result = $this->_executeCommand();

        // then
        $this->assertEquals(Command::SUCCESS, $result);
        foreach ($images as $image) {
            $this->assertTrue(
                ImageQuery::create()->filterById($image->getId())->exists(),
                "Image of type {$image->getType()} should have been kept",
            );
        }
    }

    /**
     * @throws Exception
     */
    public function testCommandDeletesImagesWhoseModelDoesNotExist(): void
    {
        // given
        $nonexistentId = 999999;
        $images = [
            $this->_createImage(type: "cover")->setArticleId($nonexistentId),
            $this->_createImage(type: "logo")->setPublisherId($nonexistentId),
            $this->_createImage(type: "portrait")->setContributorId($nonexistentId),
            $this->_createImage(type: "photo")->setStockItemId($nonexistentId),
            $this->_createImage(type: "illustration")->setPostId($nonexistentId),
            $this->_createImage(type: "illustration")->setEventId($nonexistentId),
        ];
        foreach ($images as $image) {
            $image->save();
        }

        // when
        $result = $this->_executeCommand();

        // then
        $this->assertEquals(Command::SUCCESS, $result);
        foreach ($images as $image) {
            $this->assertFalse(
                ImageQuery::create()->filterById($image->getId())->exists(),
                "Orphan image of type {$image->getType()} should have been deleted",
            );
        }
    }

    /**
     * @throws PropelException
     */
    private function _createImage(string $type, mixed ...$model): Image
    {
        // A dedicated path, so that deleting never touches real image files
        return ModelFactory::createImage(...$model, type: $type, filePath: "images-clean-test/");
    }

    /**
     * @throws Exception
     */
    private function _executeCommand(): int
    {
        $currentSite = new CurrentSite(ModelFactory::createSite());
        $imagesService = new ImagesService(Config::load(), $currentSite, new Filesystem());
        $command = new CleanImagesCommand($currentSite, $imagesService);

        return $command->execute(new ArrayInput([]), new BufferedOutput());
    }
}
