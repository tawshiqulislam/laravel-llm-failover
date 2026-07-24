<?php

namespace TawshiqulIslam\LlmFailover\Exceptions;

use InvalidArgumentException;

/**
 * Extends InvalidArgumentException for backwards compatibility: earlier
 * releases threw InvalidArgumentException for unknown drivers.
 */
class UnsupportedDriverException extends InvalidArgumentException
{
    //
}
