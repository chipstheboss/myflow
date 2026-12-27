<?php

namespace App\Enums;

/** What a delivery company may or may not offer. Creating a parcel is the only thing all of them do. */
enum CourierFeature
{
    /** Check the access details without creating anything. */
    case Check;
    /** Give a parcel's status when asked. */
    case Status;
    /** Send status updates itself. */
    case Updates;
    case Cancel;
    /** Say whether a parcel exists, from our own reference. Needed to create again safely after a timeout. */
    case Find;
    /** List the cities it knows. Without it, the city is sent as the customer wrote it. */
    case Cities;
}
