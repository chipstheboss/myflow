<?php

namespace App\Exceptions;

/** The company refused the key or the customer number. Not tried again until the seller corrects them. */
class WrongAccess extends NotDelivered {}
