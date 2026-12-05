<?php

declare(strict_types=1);

namespace Drupal\auditfiles;

/**
 * A report state on the File audit diagram.
 *
 * The state is the CSS class of the report arrow, which sets the arrow colour.
 *
 * @internal
 */
enum ReportState: string {

  // The report checked something and lists nothing. The arrow is green.
  case Ok = 'ok';

  // The report lists something. The arrow is red and broken.
  case Failing = 'failing';

  // The report had nothing to check, so the report lists nothing. The arrow is yellow. Examples: the record the report
  // checks is empty, the report needs a source that the audited graph does not have, or the graph cannot be read.
  case Empty = 'empty';

}
