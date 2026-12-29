<?php

namespace Tests\Support;

/**
 * Only the years around the current one can be billed, and the invoicing tests use fixed dates in 2027.
 */
trait TravelsToInvoicingYear
{
    protected function setUpTravelsToInvoicingYear(): void
    {
        $this->travelTo('2027-01-15 12:00:00');
    }
}
