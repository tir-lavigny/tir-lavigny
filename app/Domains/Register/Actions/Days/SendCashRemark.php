<?php

namespace App\Domains\Register\Actions\Days;

use App\Domains\Register\Mail\OperatingDayClosed;
use App\Domains\Register\Models\OperatingDay;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendCashRemark
{
    /**
     * A failure is only reported: the day is already closed.
     */
    public function execute(OperatingDay $day): void
    {
        try {
            Mail::to(User::getRegisterCloseOperatingDayRemarkEmails())->send(new OperatingDayClosed($day));
        } catch (Throwable $e) {
            report($e);

            Log::error('Operating day close remark email failed', [
                'operating_day_id' => $day->id,
                'exception' => $e,
            ]);
        }
    }
}
