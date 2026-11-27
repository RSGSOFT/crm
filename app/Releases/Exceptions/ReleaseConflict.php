<?php

declare(strict_types=1);

namespace App\Releases\Exceptions;

use RuntimeException;

/**
 * Someone else published while this person was looking at an older state.
 */
final class ReleaseConflict extends RuntimeException {}
