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

namespace Biblys\Service\MailingList;

use Biblys\Service\Config;
use Biblys\Service\MailingList\Exception\InvalidEmailAddressException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class ListmonkMailingListTest extends TestCase
{
    public function testAddContactRejectsAnAddressRefusedByListmonk()
    {
        // given
        $mailingList = $this->_createMailingListWithResponses([
            new Response(200, [], json_encode(["data" => ["results" => []]])),
            new Response(400, [], json_encode(["message" => "Ce courriel est invalide."])),
        ]);

        // then
        $this->expectException(InvalidEmailAddressException::class);
        $this->expectExceptionMessage("L'adresse jean@example n'est pas valide.");

        // when
        $mailingList->addContact("jean@example", true);
    }

    public function testAddContactKeepsOtherClientErrorsUnchanged()
    {
        // given
        $mailingList = $this->_createMailingListWithResponses([
            new Response(200, [], json_encode(["data" => ["results" => []]])),
            new Response(401, [], json_encode(["message" => "invalid session"])),
        ]);

        // then
        $this->expectException(ClientException::class);

        // when
        $mailingList->addContact("jean@example.org", true);
    }

    public function testLookupQuotesApostrophesInTheSqlExpression()
    {
        // given
        $requests = [];
        $mailingList = $this->_createMailingListWithResponses(
            [new Response(200, [], json_encode(["data" => ["results" => []]]))],
            $requests,
        );

        // when
        $mailingList->hasContact("x'or'1'='1@example.org");

        // then
        parse_str($requests[0]["request"]->getUri()->getQuery(), $query);
        $this->assertEquals("subscribers.email = 'x''or''1''=''1@example.org'", $query["query"]);
    }

    public function testRemoveContactRejectsAnInvalidAddressWithoutQueryingListmonk()
    {
        // given
        $requests = [];
        $mailingList = $this->_createMailingListWithResponses([], $requests);
        $exception = null;

        // when
        try {
            $mailingList->removeContact("' OR subscribers.email LIKE '%");
        } catch (InvalidEmailAddressException $caughtException) {
            $exception = $caughtException;
        }

        // then
        $this->assertNotNull($exception);
        $this->assertEmpty($requests);
    }

    private function _createMailingListWithResponses(array $responses, array &$requests = []): ListmonkMailingList
    {
        $config = $this->createMock(Config::class);
        $config->method("get")->willReturnMap([
            ["mailing.base_url", "http://127.0.0.1:1"],
            ["mailing.username", "user"],
            ["mailing.token", "token"],
            ["mailing.list_id", "3"],
        ]);
        $handlerStack = HandlerStack::create(new MockHandler($responses));
        $handlerStack->push(Middleware::history($requests));
        $client = new Client(["handler" => $handlerStack, "base_uri" => "http://127.0.0.1:1/"]);

        return new ListmonkMailingList($config, $client);
    }
}
