<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Rows per sheet
    |--------------------------------------------------------------------------
    |
    | The most entries loaded into one sheet. Larger collections can still be
    | edited by searching or by opening a selection from the entry listing
    | (Edit in Spreadsheet).
    |
    */

    'limit' => env('STATAMIC_SPREADSHEET_LIMIT', 2000),

    /*
    |--------------------------------------------------------------------------
    | Entries saved per request
    |--------------------------------------------------------------------------
    |
    | Big saves are sent in parts, so no request runs into the server's time
    | limit (Statamic needs about 20 ms per entry, more on slow hosting). Lower
    | it if saves still time out.
    |
    */

    'chunk' => env('STATAMIC_SPREADSHEET_CHUNK', 100),

];
