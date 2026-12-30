<?php

namespace App\Http\Controllers\BackOffice\Register;

use App\Domains\Register\Actions\Tickets\RefundTicket;
use App\Domains\Register\Exceptions\OperatingDayNotOpen;
use App\Domains\Register\Exceptions\TicketAlreadyRefunded;
use App\Domains\Register\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class TicketController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:refund ticket', only: ['refund']),
        ];
    }

    public function show(Ticket $ticket): RedirectResponse
    {
        return redirect()->route('bo.register.operating-days.show', [
            'operating_day' => $ticket->operating_day_id,
            'ticket' => $ticket->id,
        ]);
    }

    public function refund(Ticket $ticket, RefundTicket $refund): RedirectResponse
    {
        try {
            $refund->execute($ticket);
        } catch (OperatingDayNotOpen) {
            return back()->with('error', 'Impossible de rembourser un ticket d\'une journée fermée.');
        } catch (TicketAlreadyRefunded) {
            return back()->with('error', 'Ce ticket est déjà remboursé.');
        }

        return redirect()->back()->with('success', 'Ticket remboursé.');
    }
}
