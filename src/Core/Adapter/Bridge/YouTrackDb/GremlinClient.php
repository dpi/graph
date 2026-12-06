<?php

/*
 * This file is part of dpi/graph-youtrackdb-adapter.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Bridge\YouTrackDb;

use WebSocket\Client;
use WebSocket\Configuration;
use WebSocket\Exception\ExceptionInterface;
use WebSocket\Message\Binary;
use WebSocket\Middleware\CloseHandler;
use WebSocket\Middleware\PingResponder;

/**
 * A connection to a YouTrackDB server (a Gremlin Server). Sends traversals as bytecode in GraphBinary messages over a
 * WebSocket, one request at a time.
 */
final class GremlinClient
{
    /**
     * The server's default `maxContentLength`: the largest request (a traversal and its arguments) the server takes.
     */
    public const MAX_REQUEST_BYTES = 65_536;

    private const SUCCESS = 200;
    private const NO_CONTENT = 204;
    private const PARTIAL_CONTENT = 206;
    private const AUTHENTICATE = 407;

    /**
     * YouTrackDB's processor for server commands (databases and system users).
     */
    private const SERVER_COMMANDS = 'ytdbServerCommands';

    private ?Client $client = null;

    /**
     * The request whose response is being read, until the last batch arrives.
     */
    private ?ResultSet $reading = null;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $user,
        private readonly string $password,
        private readonly float $timeout = 30.0,
    ) {
    }

    /**
     * Runs the traversal in the database and returns all results.
     *
     * @return list<mixed>
     *
     * @throws GremlinException when the server reports an error
     */
    public function traverse(string $database, GremlinTraversal $traversal): array
    {
        return $this->request('bytecode', 'traversal', ['gremlin' => $traversal, 'aliases' => ['g' => $database]]);
    }

    /**
     * Runs the traversal in the database and yields results as batches arrive, so a large result is never held whole.
     * A new request made while a stream is open first reads the rest of that stream into memory.
     *
     * @return \Generator<int, mixed>
     *
     * @throws GremlinException when the server reports an error, as the results are taken
     */
    public function stream(string $database, GremlinTraversal $traversal): \Generator
    {
        $set = $this->start('bytecode', 'traversal', ['gremlin' => $traversal, 'aliases' => ['g' => $database]]);
        while (true) {
            $batch = $set->take();
            if ([] !== $batch) {
                // A request made during this batch may read the rest of the stream into memory. The loop then takes
                // those results from memory.
                foreach ($batch as $result) {
                    yield $result;
                }
                continue;
            }
            if ($set->done) {
                if (null !== $set->error) {
                    throw $set->error;
                }

                return;
            }
            $this->readBatch($set);
        }
    }

    /**
     * The databases on the server, without the server's system database.
     *
     * @return list<string>
     */
    public function databases(): array
    {
        return array_values(array_filter($this->request('ytdb-server-command-list-databases', self::SERVER_COMMANDS, []), is_string(...)));
    }

    public function exists(string $database): bool
    {
        return true === ($this->request('ytdb-server-command-exists', self::SERVER_COMMANDS, ['ytdb-database-name-parameter' => $database])[0] ?? false);
    }

    /**
     * Creates the database on disk, with the client's user as admin. Throws GremlinException when the database exists
     * (the server's create-if-missing command is broken in 0.5.0-beta).
     */
    public function create(string $database): void
    {
        $this->request('ytdb-server-command-create-database', self::SERVER_COMMANDS, [
            'ytdb-database-name-parameter' => $database,
            'ytdb-database-type-parameter' => 'DISK',
            'ytdb-user-credentials-parameter' => [$this->user, $this->password, 'admin'],
        ]);
    }

    public function drop(string $database): void
    {
        $this->request('ytdb-server-command-drop-database', self::SERVER_COMMANDS, ['ytdb-database-name-parameter' => $database]);
    }

    /**
     * @param array<string, mixed> $args
     *
     * @return list<mixed>
     */
    private function request(string $op, string $processor, array $args): array
    {
        $set = $this->start($op, $processor, $args);
        while (!$set->done) {
            $this->readBatch($set);
        }
        if (null !== $set->error) {
            throw $set->error;
        }

        return $set->results;
    }

    /**
     * Sends a request, after reading any open stream to the end.
     *
     * @param array<string, mixed> $args
     */
    private function start(string $op, string $processor, array $args): ResultSet
    {
        $open = $this->reading;
        while (null !== $open && !$open->done) {
            $this->readBatch($open);
        }
        $set = new ResultSet(random_bytes(16));
        $this->send(GraphBinary::request($set->requestId, $op, $processor, $args));

        return $this->reading = $set;
    }

    /**
     * Reads the next message for the current request: a batch of results, the last batch, an error, or a request for
     * credentials.
     */
    private function readBatch(ResultSet $set): void
    {
        $response = GraphBinary::response($this->receive());
        switch ($response['code']) {
            case self::AUTHENTICATE:
                $this->send(GraphBinary::request($set->requestId, 'authentication', '', ['sasl' => base64_encode("\0{$this->user}\0{$this->password}")]));

                return;
            case self::PARTIAL_CONTENT:
                array_push($set->results, ...self::listOf($response['result']));

                return;
            case self::SUCCESS:
                array_push($set->results, ...self::listOf($response['result']));
                break;
            case self::NO_CONTENT:
                break;
            default:
                $set->error = new GremlinException($response['message'] ?? 'Gremlin Server error', $response['code']);
        }
        $set->done = true;
        $this->reading = null;
    }

    /**
     * @return list<mixed>
     */
    private static function listOf(mixed $result): array
    {
        return is_array($result) && array_is_list($result) ? $result : [$result];
    }

    private function send(string $message): void
    {
        try {
            $this->client()->send(new Binary($message));
        } catch (ExceptionInterface $e) {
            [$this->client, $this->reading] = [null, null];
            throw new GremlinException("Lost the connection to YouTrackDB at {$this->host}:{$this->port}: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Reads the next binary message. Pings and close frames are handled here.
     */
    private function receive(): string
    {
        try {
            do {
                $message = $this->client()->receive();
            } while (!$message instanceof Binary);
        } catch (ExceptionInterface $e) {
            [$this->client, $this->reading] = [null, null];
            throw new GremlinException("Lost the connection to YouTrackDB at {$this->host}:{$this->port}, or it took longer than {$this->timeout} s to answer: {$e->getMessage()}", 0, $e);
        }

        return $message->getContent();
    }

    private function client(): Client
    {
        $configuration = new Configuration();
        $configuration->setTimeout($this->timeout);
        $configuration->setFrameSize(self::MAX_REQUEST_BYTES * 4);

        return $this->client ??= new Client("ws://{$this->host}:{$this->port}/gremlin", $configuration)
            ->addMiddleware(new CloseHandler())
            ->addMiddleware(new PingResponder());
    }
}
