<?php

namespace App\Stores\Types;

use App\Enums\StoreMode;
use App\Stores\Connector;

/** Orders kept in a spreadsheet, or taken out of any platform. App\Stores\Csv reads the file. */
class CsvFile extends Connector
{
    protected const STEPS = ['example', 'fill', 'send'];

    public function mode(): StoreMode
    {
        return StoreMode::File;
    }
}
