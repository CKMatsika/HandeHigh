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
    ) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        $verb = $this->decision === 'approved' ? 'approved' : 'rejected';

        return [
            'type' => 'procurement_requisition_reviewed',
            'title' => 'Requisition ' . ucfirst($verb),
            'message' => "Your requisition {$this->requisition->requisition_number} was {$verb} by {$this->reviewerName}." . ($this->comments ? " Note: {$this->comments}" : ''),
            'requisition_id' => $this->requisition->id,
            'requisition_number' => $this->requisition->requisition_number,
            'decision' => $this->decision,
            'url' => route('admin.procurement.requisitions.show', $this->requisition),
        ];
    }
}
