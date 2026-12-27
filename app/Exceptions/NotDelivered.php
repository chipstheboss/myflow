<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The outside service surely did nothing, so trying again is safe.
 *
 * Any other error means "we do not know", and the engine never repeats the call.
 */
class NotDelivered extends RuntimeException {}
