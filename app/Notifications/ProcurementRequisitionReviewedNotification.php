<?php

namespace App\Notifications;

use App\Models\ProcurementRequisition;
use Illuminate\Notifications\Notification;

class ProcurementRequisitionReviewedNotification extends Notification
{
    public function __construct(
        private ProcurementRequisition $requisition,
        private string $decision,
        private string $reviewerName,
        private ?string $comments = null,
        private bool $forProcurementChair = false,
    ) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        if ($this->forProcurementChair) {
            return [
                'type' => 'procurement_requisition_chair_queue',
                'title' => 'Approved Requisition Ready (Procurement Chair)',
                'message' => "Requisition {$this->requisition->requisition_number} was approved by {$this->reviewerName} and routed to your Deputy Head / Procurement Chair queue for RFQ or Purchase Order action.",
                'requisition_id' => $this->requisition->id,
                'requisition_number' => $this->requisition->requisition_number,
                'decision' => 'approved',
                'url' => route('admin.procurement.requisitions.show', $this->requisition),
            ];
        }

        [$title, $verb] = match ($this->decision) {
            'approved' => ['Requisition Approved → Sent to Procurement Chair', 'approved and forwarded to the Procurement Chair (Deputy Head)'],
            'on_hold' => ['Requisition Placed On Hold', 'placed on hold'],
            'returned' => ['Requisition Sent Back for Review', 'sent back for your review and revision'],
            default => ['Requisition Declined', 'declined'],
        };

        return [
            'type' => 'procurement_requisition_reviewed',
            'title' => $title,
            'message' => "Your requisition {$this->requisition->requisition_number} was {$verb} by {$this->reviewerName}." . ($this->comments ? " Note: {$this->comments}" : ''),
            'requisition_id' => $this->requisition->id,
            'requisition_number' => $this->requisition->requisition_number,
            'decision' => $this->decision,
            'url' => route('admin.procurement.requisitions.show', $this->requisition),
        ];
    }
}
