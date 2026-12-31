<?php

namespace App\Notifications;

use App\Models\ProcurementRequisition;
use Illuminate\Notifications\Notification;

class ProcurementRequisitionSubmittedNotification extends Notification
{
    public function __construct(
        private ProcurementRequisition $requisition,
    ) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        $requesterName = $this->requisition->requester?->name ?? 'Staff Member';
        $departmentName = $this->requisition->department?->name ?? 'General';

        return [
            'type' => 'procurement_requisition_submitted',
            'title' => 'Procurement Requisition Awaiting Approval',
            'message' => "{$requesterName} ({$departmentName}) submitted requisition {$this->requisition->requisition_number} for your authorization.",
            'requisition_id' => $this->requisition->id,
            'requisition_number' => $this->requisition->requisition_number,
            'url' => route('admin.procurement.requisitions.show', $this->requisition),
        ];
    }
}
