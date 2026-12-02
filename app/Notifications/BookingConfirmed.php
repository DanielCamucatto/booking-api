<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent through the queue, and only once the transaction that confirmed the booking commits. */
final class BookingConfirmed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Booking $booking)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tz = $this->booking->resource->timezone;

        return (new MailMessage)
            ->subject("Booking confirmed: {$this->booking->resource->name}")
            ->line(sprintf(
                '%s, %s to %s (%s).',
                $this->booking->resource->name,
                $this->booking->starts_at->setTimezone($tz)->format('D j M Y, H:i'),
                $this->booking->ends_at->setTimezone($tz)->format('H:i'),
                $tz,
            ));
    }
}
