<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Factory;

final class Dsn
{
    private string $scheme;
    private string $host;
    private ?string $user;
    private ?string $password;
    private ?int $port;
    private ?string $path;
    /**
     * @var array<array-key, mixed>
     */
    private array $options;

    public function __construct(
        private readonly string $dsn,
    ) {
        if (1 !== preg_match('~^([a-z][a-z0-9+.-]*)://([^/?#]*)([^?#]*)(?:\?([^#]*))?~i', $dsn, $m)) {
            throw new \InvalidArgumentException('A graph DSN looks like scheme://user:password@host:port/path?option=value');
        }
        [, $scheme, $authority, $path] = $m + [3 => ''];

        $this->scheme = strtolower($scheme);
        $this->path = '' === $path ? null : $path;
        parse_str($m[4] ?? '', $options);
        $this->options = $options;

        $this->user = $this->password = null;
        if (false !== ($at = strrpos($authority, '@'))) {
            $userInfo = explode(':', substr($authority, 0, $at), 2);
            $this->user = urldecode($userInfo[0]);
            $this->password = isset($userInfo[1]) ? urldecode($userInfo[1]) : null;
            $authority = substr($authority, $at + 1);
        }

        $this->port = null;
        if (1 === preg_match('~^(.*):(\d+)$~', $authority, $hostPort)) {
            [, $authority, $port] = $hostPort;
            $this->port = (int) $port;
        }
        $this->host = $authority;
    }

    public function getScheme(): string
    {
        return $this->scheme;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getUser(): ?string
    {
        return $this->user;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function getPort(?int $default = null): ?int
    {
        return $this->port ?? $default;
    }

    public function getPath(): ?string
    {
        return $this->path;
    }

    public function getOption(string $key, mixed $default = null): mixed
    {
        return $this->options[$key] ?? $default;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function getOriginalDsn(): string
    {
        return $this->dsn;
    }

    #[\NoDiscard]
    public function withoutOption(string $key): self
    {
        $fragment = explode('#', $this->dsn, 2);
        $query = explode('?', $fragment[0], 2);
        $kept = array_filter(explode('&', $query[1] ?? ''), static fn (string $pair): bool => '' !== $pair && urldecode(explode('=', $pair, 2)[0]) !== $key);

        return new self($query[0] . ([] === $kept ? '' : '?' . implode('&', $kept)) . (isset($fragment[1]) ? '#' . $fragment[1] : ''));
    }
}
