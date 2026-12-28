<?php

namespace App\Enums;

/** What a type of store can do. MyFlow adapts to what is missing. */
enum StoreFeature
{
    /** It sends each order to the seller's address. */
    case Receive;
    /** It can be asked for its recent orders. */
    case Import;
    /** It accepts the order's status. */
    case SendStatus;
    /** It accepts the parcel's number. */
    case SendTracking;
    /** It places its own test order when asked. Simulated stores only. */
    case TestOrder;
}
