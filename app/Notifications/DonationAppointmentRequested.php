<?php

namespace App\Notifications;

use App\Models\DonationAppointment;
use App\Models\Donor;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class DonationAppointmentRequested extends Notification
{
    use Queueable;

    public function __construct(public DonationAppointment $appointment, public Donor $donor) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Donation appointment request',
            'message' => $this->donor->full_name.' requested a donation visit. Review the donor profile and schedule a screening appointment.',
            'donor_id' => $this->donor->id,
            'appointment_id' => $this->appointment->id,
            'facility_id' => $this->appointment->facility_id,
        ];
    }
}
