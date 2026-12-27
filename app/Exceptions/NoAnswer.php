<?php

namespace App\Exceptions;

use RuntimeException;

/** A timeout or an answer we cannot read. The company may have done what we asked. */
class NoAnswer extends RuntimeException {}
