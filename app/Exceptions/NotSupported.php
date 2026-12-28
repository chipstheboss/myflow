<?php

namespace App\Exceptions;

use LogicException;

/** The company or the store does not offer this. Ask supports() first. */
class NotSupported extends LogicException {}
