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


namespace Command;

use Biblys\Test\ModelFactory;
use Model\Site;
use Model\SiteQuery;
use PHPUnit\Framework\TestCase;
use Propel\Runtime\Exception\PropelException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class SiteConfigureCommandTest extends TestCase
{
    /** @var Site[]  */
    private array $sitesCreated = [];

    public function setUp(): void
    {
        $this->sitesCreated = [];
    }

    /**
     * @throws PropelException
     */
    public function testExecuteCreatesASite(): void
    {
        // given
        $command = new SiteConfigureCommand();
        $commandTester = new CommandTester($command);

        // when
        $commandTester->execute([
            "name" => "Éditions Example",
            "url" => "https://example.org",
            "email" => "contact@example.org",
        ]);

        // then
        $site = SiteQuery::create()->findOneByTitle("Éditions Example");
        $this->sitesCreated[] = $site;
        $this->assertNotNull($site);

        $this->assertEquals(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString(
            "Le site Éditions Example a été créé avec succès.",
            $commandTester->getDisplay()
        );
        $this->assertStringContainsString(
            "Il sera accessible à l'adresse https://example.org.",
            $commandTester->getDisplay()
        );
    }

    /**
     * @throws PropelException
     */
    public function testExecuteShowsErrorIfUrlIsInvalid(): void
    {
        // given
        $command = new SiteConfigureCommand();
        $commandTester = new CommandTester($command);
        $commandTester->setInputs([
            "Éditions Example",
            "example.org",
            "https://example.org",
            "contact@example.org",
            "yes",
        ]);

        // when
        $commandTester->execute([]);

        // then
        $display = $commandTester->getDisplay();
        $unwrappedDisplay = preg_replace("/\s+/", " ", $display);
        $this->assertStringContainsString(
            "L'URL example.org n'est pas valide. L'URL doit avoir la forme https://example.org.",
            $unwrappedDisplay
        );
        $this->assertEquals(Command::SUCCESS, $commandTester->getStatusCode());
    }

    /**
     * @throws PropelException
     */
    public function testExecuteShowsErrorIfEmailIsInvalid(): void
    {
        // given
        $command = new SiteConfigureCommand();
        $commandTester = new CommandTester($command);
        $commandTester->setInputs([
            "Éditions Example",
            "https://example.org",
            "example.org",
            "contact@example.org",
            "yes",
        ]);

        // when
        $commandTester->execute([]);

        // then
        $display = $commandTester->getDisplay();
        $unwrappedDisplay = preg_replace("/\s+/", " ", $display);
        $this->assertStringContainsString(
            "L'adresse e-mail example.org n'est pas valide. L'adresse doit avoir la forme contact@example.org.",
            $unwrappedDisplay
        );
        $this->assertEquals(Command::SUCCESS, $commandTester->getStatusCode());
    }

    /**
     * @throws PropelException
     */
    public function testExecuteUpdatesExistingSite(): void
    {
        // given
        ModelFactory::createSite(title: "Site existant");
        $command = new SiteConfigureCommand();
        $commandTester = new CommandTester($command);

        // when
        $commandTester->execute([
            "name" => "Nouveau titre",
            "url" => "https://nouveau-site.org",
            "email" => "contact@nouveau-site.org",
        ]);

        // then
        $site = SiteQuery::create()->findOne();
        $this->sitesCreated[] = $site;
        $this->assertEquals(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertEquals("Nouveau titre", $site->getTitle());
        $this->assertEquals("https://nouveau-site.org", $site->getDomain());
    }
}
