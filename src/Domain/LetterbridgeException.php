<?php

declare(strict_types=1);

namespace Letterbridge\Domain;

use RuntimeException;

/**
 * Base class for every exception the domain core throws, so callers can catch
 * "a business rule said no" separately from programming or infrastructure errors.
 */
abstract class LetterbridgeException extends RuntimeException {}
