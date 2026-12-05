<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Url;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\UserSession;
use Drupal\Core\Url;

/**
 * The visitor that the site URLs in the graph are for.
 *
 * The visitor has these roles, or ROLES when none are given.
 *
 * The page of an entity, the page aliases and the redirects to a page are in
 * the graph only when the visitor can reach the page. The graph has no URL that
 * only an editor could use. For example, the page of a media item when media
 * have no separate page, since the media canonical route is the edit form. An
 * unpublished page is also skipped.
 *
 * The visitor is a user with no account. With only the `anonymous` role, the
 * visitor is anonymous (uid 0). Otherwise the visitor uses an id that no
 * account has, so a check for own content (edit own) never passes. With no
 * roles, there is no visitor to check for, and every URL is in the graph.
 */
final class Visitor
{
    /**
     * The roles of the visitor that the graph is built for: anonymous visitors,
     * who the site is for.
     */
    public const ROLES = [AccountInterface::ANONYMOUS_ROLE];

    /**
     * The uid of a visitor who is not anonymous, which no account has.
     */
    private const NO_ACCOUNT = \PHP_INT_MAX;

    private ?AccountInterface $account = null;

    private bool $built = false;

    /**
     * @param list<string> $roles
     *   the visitor roles. With no roles, every URL is in the graph.
     */
    public function __construct(
        private readonly array $roles = self::ROLES,
    ) {
    }

    /**
     * Checks whether the visitor can see the page of an entity (the canonical
     * URL).
     *
     * True with no visitor.
     */
    public function canViewPage(EntityInterface $entity): bool
    {
        try {
            return $this->canAccess($entity->toUrl('canonical'));
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * Checks whether the visitor can reach a path of the site (`/node/12`,
     * `/about`).
     *
     * True for a path that Drupal does not route, since Drupal does not control
     * access to that path. True with no visitor.
     */
    public function canAccessPath(string $path): bool
    {
        try {
            return $this->canAccess(Url::fromUserInput($path));
        } catch (\InvalidArgumentException) {
            return true;
        }
    }

    /**
     * Checks whether the visitor can reach a URL.
     *
     * True with no visitor.
     */
    public function canAccess(Url $url): bool
    {
        $account = $this->account();

        return null === $account || $url->access($account);
    }

    /**
     * Gets the visitor as a user, or null when the visitor has no roles.
     */
    public function account(): ?AccountInterface
    {
        if (!$this->built) {
            $this->built = true;
            $roles = $this->roles;
            $anonymous = [] === array_diff($roles, [AccountInterface::ANONYMOUS_ROLE]);
            $this->account = [] === $roles ? null : new UserSession([
                'uid' => $anonymous ? 0 : self::NO_ACCOUNT,
                'roles' => $anonymous ? [AccountInterface::ANONYMOUS_ROLE] : array_values(array_unique([AccountInterface::AUTHENTICATED_ROLE, ...array_diff($roles, [AccountInterface::ANONYMOUS_ROLE])])),
            ]);
        }

        return $this->account;
    }
}
