<?php

declare(strict_types=1);

namespace App\Crm\Exceptions;

use RuntimeException;

/**
 * The model answered but gave no usable solution or report; the ticket is tried again on a later run.
 */
final class ReportFailed extends RuntimeException {}
