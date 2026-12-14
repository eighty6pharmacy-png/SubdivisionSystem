<?php

namespace App\Mail;

use App\Models\Incident;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NewIncidentReportedMail extends Mailable
{
    use Queueable, SerializesModels;

    public Incident $incident;
    public string $referenceId;
    public string $reporterName;
    public string $reporterContact;
    public ?string $lotLabel;
    public string $reportedAt;
    public string $incidentUrl;
    public int $photoCount;
    public bool $hasVideo;

    /**
     * Create a new message instance.
     */
    public function __construct(Incident $incident)
    {
        $incident->loadMissing(['user.lots']);

        $this->incident = $incident;
        $this->referenceId = 'INC-' . str_pad((string) $incident->id, 5, '0', STR_PAD_LEFT);
        $this->reporterName = trim((string) ($incident->reporter_name ?: ($incident->user?->name ?: 'Resident')));
        $this->reporterContact = trim((string) ($incident->user?->contact_number ?: 'N/A'));

        $lot = $incident->user?->lots?->first();
        $this->lotLabel = $lot ? "Block {$lot->block}, Lot {$lot->lot_number}" : null;

        $tz = config('app.timezone', 'Asia/Manila');
        $this->reportedAt = $incident->created_at
            ? Carbon::parse($incident->created_at)->timezone($tz)->format('F d, Y \a\t g:i A')
            : Carbon::now($tz)->format('F d, Y \a\t g:i A');

        $this->incidentUrl = url('/admin/incidents/' . $incident->id);

        $photoCount = 0;
        if (!empty($incident->image_url)) {
            $decoded = json_decode((string) $incident->image_url, true);
            $photoCount = is_array($decoded) ? count($decoded) : 1;
        }
        $this->photoCount = $photoCount;
        $this->hasVideo = !empty($incident->video_url);
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[Urgent] New Incident Report ({$this->referenceId}): {$this->incident->subject}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.new-incident',
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
