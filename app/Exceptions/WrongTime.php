<?php

namespace App\Exceptions;

use RuntimeException;

/** Signed correctly, but too long ago: perhaps someone is sending an old request again. */
class WrongTime extends RuntimeException {}
