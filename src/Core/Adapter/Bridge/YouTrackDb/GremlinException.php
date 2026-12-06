<?php

/*
 * This file is part of dpi/graph-youtrackdb-adapter.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Bridge\YouTrackDb;

/**
 * An error from a YouTrackDB server or the connection. The code is Gremlin Server's status code (500: the traversal
 * failed, 597: the server could not run the traversal, 401: wrong credentials), or 0 for a connection error.
 */
final class GremlinException extends \RuntimeException
{
}
