<?php

namespace App\Domains\Register\Exceptions;

use App\Domains\Register\Models\Ticket;
use RuntimeException;

class TicketAlreadyRefunded extends RuntimeException
{
    public static function for(Ticket $ticket): self
    {
        return new self("Ticket #{$ticket->id} is already refunded.");
    }
}
