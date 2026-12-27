<?php

namespace App\Exceptions;

use LogicException;

/** The company does not offer this. Ask Courier::supports() first. */
class NotSupported extends LogicException {}
