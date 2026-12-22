<?php

namespace App\Http\Resources\BackOffice;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lists the fields a back-office page receives, so that pages do not depend on the database columns.
 *
 * Sent without the "data" wrapper: a page reads `invoice.total`, not `invoice.data.total`.
 */
abstract class PageResource extends JsonResource
{
    public static $wrap = null;
}
