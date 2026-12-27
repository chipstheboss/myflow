<?php

namespace App\Exceptions;

/** The company answered no to this parcel. Asking again would give the same answer. */
class ParcelRefused extends NotDelivered {}
